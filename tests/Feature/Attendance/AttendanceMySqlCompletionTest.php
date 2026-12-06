<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Feature\Attendance;

use App\Services\Attendance\AttendanceSampleDataService;
use Illuminate\Support\Facades\DB;
use Tests\Support\AttendanceMySqlTestGuard;

/** Same foundation behavior on explicitly authorised local MySQL data, never the shared server. */
class AttendanceMySqlCompletionTest extends AttendanceCompletionTest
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

    public function test_historical_timestamp_evidence_uses_mysql_epoch_not_raw_utc_label(): void
    {
        $zone = DB::selectOne('SELECT @@session.time_zone zone')->zone;
        try {
            DB::statement("SET time_zone = '+08:00'");
            foreach (['classes', 'student_group'] as $table) {
                DB::table($table)->update(['created_at' => '2026-12-06 09:00:00', 'updated_at' => '2026-12-06 09:00:00']);
            }
            $plan = app(AttendanceSampleDataService::class)->plan($this->termId)['summary'];
            $this->assertSame(1, $plan['records']);
        } finally {
            DB::statement('SET time_zone = ?', [$zone]);
        }
    }
}
