<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\Strategies\QrCheckInStrategy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\AttendanceMySqlTestGuard;

class AttendanceMySqlLifecycleTest extends AttendanceLifecycleTest
{
    protected function configureDatabase(): void
    {
        $settings = config('attendance.mysql_test');
        if (! ($settings['enabled'] ?? false)) {
            $this->markTestSkipped('Explicit local M2 MySQL test configuration is required.');
        }
        $connection = AttendanceMySqlTestGuard::connection($settings, [
            config('database.connections.mysql.database'), config('database.connections.mariadb.database'),
            env('M2_SHARED_MYSQL_DATABASE'),
        ]);
        config(['database.default' => 'm2_test', 'database.connections.m2_test' => $connection]);
        $database = DB::connection('m2_test');
        $identity = $database->selectOne('SELECT @@hostname AS server_hostname');
        AttendanceMySqlTestGuard::assertLocalServer((string) $identity->server_hostname, (string) gethostname());
        AttendanceMySqlTestGuard::assertEmptyDatabase($database);
    }

    public function test_real_mariadb_concurrent_check_in_closure_and_regeneration(): void
    {
        // The guard proved this database contains no application data before fixtures were created.
        // Workers need committed fixtures. Cleanup below touches only this verified, dedicated test schema.
        $window = $this->open();
        $originalOpening = $window->first_opened_at->toIso8601String();
        DB::commit();
        $runPair = function (array $operations) use ($originalOpening): array {
            $processes = [];
            $session = $this->session->fresh();
            $window = AttendanceWindow::where('class_session_id', $session->id)->firstOrFail();
            $qrToken = app(QrCheckInStrategy::class)->issue($window, CarbonImmutable::parse('2026-12-06 02:00:00', 'UTC'))['token'];
            DB::beginTransaction();
            ClassSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            try {
                foreach ($operations as $operation) {
                    $payload = json_encode(['operation' => $operation,
                        'actor_id' => $operation === 'check-in' ? $this->student->id : $this->tutor->id,
                        'session_id' => $session->id, 'credential' => $qrToken,
                        'now' => '2026-12-06 02:00:00'], JSON_THROW_ON_ERROR);
                    $process = new Process(
                        [PHP_BINARY, base_path('tests/Support/AttendanceConcurrentWorker.php')],
                        base_path(), ['APP_BASE_PATH' => base_path(), 'M2_CONCURRENCY_PAYLOAD' => $payload,
                            'M2_CONCURRENCY_APP_KEY' => config('app.key'),
                            'M2_CONCURRENCY_QR_JWT_SECRET' => config('attendance.qr_jwt_secret')], timeout: 20);
                    $process->start();
                    $processes[] = $process;
                }
                foreach ($processes as $process) {
                    $process->waitUntil(fn ($type, $output) => str_contains($output, 'READY'));
                    $this->assertTrue($process->isRunning(), 'The worker must be waiting on the real session row lock.');
                }
            } finally {
                DB::commit();
            }
            $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                $safeOutput = str_replace("READY\n", '', $process->getOutput());
                $statuses[] = json_decode($safeOutput, true, flags: JSON_THROW_ON_ERROR)['status'];
                $this->assertSame(0, $process->getExitCode(), 'Worker failed without exposing private exception details.');
            }
            $this->assertSame($originalOpening, $window->fresh()->first_opened_at->toIso8601String());

            return $statuses;
        };
        try {
            $statuses = $runPair(['check-in', 'check-in']);
            sort($statuses);
            $this->assertSame([200, 409], $statuses);
            $this->assertSame(1, AttendanceRecordChange::where('event_type', 'attendance.checked_in')->count());

            foreach ([['check-in', 'close'], ['check-in', 'regenerate']] as $pair) {
                $copy = ClassSession::create($this->session->only(['timetable_slot_id', 'session_date', 'starts_at', 'ends_at', 'status']));
                $this->session = $copy;
                app(AttendanceService::class)->open($this->tutor, $copy);
                $statuses = $runPair($pair);
                $this->assertSame(200, $statuses[1]);
                $this->assertContains($statuses[0], $pair[1] === 'close' ? [200, 409] : [200, 422]);
                $record = AttendanceRecord::where('class_session_id', $copy->id)->firstOrFail();
                if ($pair[1] === 'close') {
                    $this->assertSame('closed', $record->window->state->value);
                    $this->assertContains($record->outcome->value, ['present', 'absent']);
                } else {
                    $this->assertSame('2026-12-06 02:15:00', $record->window->late_deadline_at->format('Y-m-d H:i:s'));
                }
            }
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $connection = DB::connection('m2_test');
            $this->assertSame('attendchain_m2_test', $connection->getDatabaseName());
            AttendanceMySqlTestGuard::assertLocalServer((string) $connection->selectOne('SELECT @@hostname AS h')->h, (string) gethostname());
            $tables = $connection->getSchemaBuilder()->getTableListing($connection->getDatabaseName(), false);
            $connection->statement('SET FOREIGN_KEY_CHECKS=0');
            try {
                foreach ($tables as $table) {
                    if (! in_array($table, ['migrations', 'session_schedule_locks'], true)) {
                        $connection->table($table)->delete();
                    }
                }
            } finally {
                $connection->statement('SET FOREIGN_KEY_CHECKS=1');
            }
            AttendanceMySqlTestGuard::assertEmptyDatabase($connection);
        }
    }
}
