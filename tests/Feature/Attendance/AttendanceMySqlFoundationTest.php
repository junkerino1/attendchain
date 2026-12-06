<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Feature\Attendance;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Runs the same foundation behavior/constraint tests on an explicitly authorised test schema. */
class AttendanceMySqlFoundationTest extends AttendanceFoundationTest
{
    protected function configureDatabase(): void
    {
        $settings = config('attendance.mysql_test');
        if (! ($settings['enabled'] ?? false)) {
            $this->markTestSkipped('M2 MySQL execution requires explicit test-only connection configuration.');
        }
        foreach (['host', 'database', 'username'] as $key) {
            if (! is_string($settings[$key] ?? null) || trim($settings[$key]) === '') {
                throw new RuntimeException('Missing M2_MYSQL_TEST_'.strtoupper($key).' configuration.');
            }
        }
        if (! preg_match('/^attendchain_m2_test(?:_[a-zA-Z0-9]+)*$/D', $settings['database'])) {
            throw new RuntimeException('MySQL verification requires an explicitly dedicated attendchain_m2_test schema.');
        }
        if ($settings['database'] === config('database.connections.mysql.database')
            || $settings['database'] === config('database.connections.mariadb.database')) {
            throw new RuntimeException('Refusing to use an application database for M2 verification.');
        }
        if ($settings['password'] === null) {
            throw new RuntimeException('Set M2_MYSQL_TEST_PASSWORD explicitly; credentials are never guessed.');
        }
        config(['database.default' => 'm2_test', 'database.connections.m2_test' => [
            'driver' => 'mysql', 'host' => $settings['host'], 'port' => $settings['port'],
            'database' => $settings['database'], 'username' => $settings['username'], 'password' => $settings['password'],
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
        ]]);
        // The owner creates the dedicated empty DB. Never create/drop/reset a schema here.
        $connection = DB::connection('m2_test');
        $tables = $connection->select('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$settings['database']]);
        if ($tables !== [] && ! $connection->getSchemaBuilder()->hasTable('attendance_windows')) {
            throw new RuntimeException('Test schema is nonempty but lacks M2 tables; inspect it before authorising migrations.');
        }
    }
}
