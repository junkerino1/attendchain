<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecordChange;
use App\Models\ClassSession;
use App\Services\Attendance\AttendanceService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\AttendanceMySqlTestGuard;

/** Same foundation behavior on explicitly authorised local MySQL data, never the shared server. */
class AttendanceMySqlCentralCheckInTest extends AttendanceCentralCheckInTest
{
    protected function configureDatabase(): void
    {
        $settings = config('attendance.mysql_test');
        if (! ($settings['enabled'] ?? false)) {
            $this->markTestSkipped('M2 MySQL execution requires explicit test-only connection configuration.');
        }
        $connection = AttendanceMySqlTestGuard::connection($settings, [
            config('database.connections.mysql.database'),
            config('database.connections.mariadb.database'),
            env('M2_SHARED_MYSQL_DATABASE'),
        ]);
        config(['database.default' => 'm2_test', 'database.connections.m2_test' => $connection]);

        // Only read metadata until server identity and schema contents are verified.
        $database = DB::connection('m2_test');
        $identity = $database->selectOne('SELECT @@hostname AS server_hostname');
        AttendanceMySqlTestGuard::assertLocalServer((string) $identity->server_hostname, (string) gethostname());
        AttendanceMySqlTestGuard::assertEmptyDatabase($database);
    }

    public function test_actual_concurrent_central_submissions_regeneration_closure_ambiguity_and_limits(): void
    {
        $w = $this->open();
        $this->setPin($w, '012345');
        $key = config('app.key');
        DB::commit();
        $run = function (array $ops, string $pin, string $now, ?int $other = null) use ($key) {
            DB::beginTransaction();
            DB::table('attendance_check_in_guards')->where('guard_key', 'credentials')->lockForUpdate()->first();
            $processes = [];
            try {
                foreach ($ops as $op) {
                    $payload = ['operation' => $op, 'actor_id' => $op === 'central-pin' ? $this->student->id : $this->tutor->id,
                        'session_id' => $op === 'collide' ? $other : $this->session->id, 'credential' => $pin, 'now' => $now];
                    $p = new Process([PHP_BINARY, base_path('tests/Support/AttendanceConcurrentWorker.php')], base_path(),
                        ['APP_BASE_PATH' => base_path(), 'M2_CONCURRENCY_PAYLOAD' => json_encode($payload), 'M2_CONCURRENCY_APP_KEY' => $key], timeout: 40);
                    $p->start();
                    $processes[] = $p;
                }
                foreach ($processes as $p) {
                    $p->waitUntil(fn ($type, $output) => str_contains($output, 'READY'));
                }
            } finally {
                DB::commit();
            }
            $statuses = [];
            foreach ($processes as $p) {
                $p->wait();
                $this->assertSame(0, $p->getExitCode());
                $statuses[] = json_decode(str_replace("READY\n", '', $p->getOutput()), true, flags: JSON_THROW_ON_ERROR)['status'];
            }

            return $statuses;
        };
        try {
            $statuses = $run(['central-pin', 'central-pin'], '012345', '2026-12-06 02:00:00');
            sort($statuses);
            $this->assertSame([200, 409], $statuses);
            $this->assertSame(1, AttendanceRecordChange::where('event_type', 'attendance.checked_in')->count());
            foreach (['regenerate', 'close', 'collide'] as $i => $mutation) {
                $copy = ClassSession::create(['timetable_slot_id' => $this->session->timetable_slot_id, 'session_date' => '2026-12-06', 'starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00', 'status' => 'scheduled']);
                $this->session = $copy;
                $window = app(AttendanceService::class)->open($this->tutor, $copy);
                $pin = (string) (123450 + $i);
                $this->setPin($window, $pin);
                $other = $mutation === 'collide' ? $this->second('888888') : null;
                $statuses = $run(['central-pin', $mutation], $pin, '2026-12-06 02:0'.($i + 1).':00', $other?->class_session_id);
                $this->assertSame(200, $statuses[1]);
                $this->assertContains($statuses[0], [200, 409, 422]);
                $this->assertLessThanOrEqual(1, AttendanceRecordChange::where('attendance_window_id', $window->id)->where('event_type', 'attendance.checked_in')->count());
            }
            $statuses = $run(array_fill(0, 6, 'central-pin'), '999999', '2026-12-06 02:05:00');
            sort($statuses);
            $this->assertSame([422, 422, 422, 422, 422, 429], $statuses);
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }$db = DB::connection('m2_test');
            $this->assertSame('attendchain_m2_test', $db->getDatabaseName());
            AttendanceMySqlTestGuard::assertLocalServer((string) $db->selectOne('SELECT @@hostname h')->h, (string) gethostname());
            $db->statement('SET FOREIGN_KEY_CHECKS=0');
            try {
                foreach ($db->getSchemaBuilder()->getTableListing($db->getDatabaseName(), false) as $table) {
                    if (! in_array($table, ['migrations', 'session_schedule_locks'], true)) {
                        $db->table($table)->delete();
                    }
                }
            } finally {
                $db->statement('SET FOREIGN_KEY_CHECKS=1');
            }
            AttendanceMySqlTestGuard::assertEmptyDatabase($db);
        }
    }
}
