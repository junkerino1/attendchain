<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Unit\Attendance;

use Illuminate\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AttendanceMySqlTestGuard;

class AttendanceMySqlTestGuardTest extends TestCase
{
    private function settings(): array
    {
        return ['host' => '127.0.0.1', 'port' => 3306, 'database' => 'attendchain_m2_test',
            'username' => 'isolated_fixture', 'password' => bin2hex(random_bytes(16))];
    }

    public static function unsafeSettings(): array
    {
        return [
            'remote host' => ['host', 'shared.example.test'],
            'private network server' => ['host', '192.168.1.10'],
            'wildcard address' => ['host', '0.0.0.0'],
            'unsafe schema' => ['database', 'attendchain'],
            'SQL identifier injection' => ['database', 'attendchain_m2_test;DROP TABLE users'],
            'missing password' => ['password', null],
            'invalid port' => ['port', 0],
            'missing user' => ['username', ''],
        ];
    }

    #[DataProvider('unsafeSettings')]
    public function test_unsafe_settings_are_rejected_before_connecting(string $key, mixed $value): void
    {
        $settings = array_replace($this->settings(), [$key => $value]);
        $this->expectException(RuntimeException::class);
        AttendanceMySqlTestGuard::connection($settings, []);
    }

    public function test_loopback_configuration_is_explicit_and_does_not_inherit_database_url(): void
    {
        foreach (['localhost', '127.0.0.1', '::1'] as $host) {
            $settings = array_replace($this->settings(), ['host' => $host]);
            $connection = AttendanceMySqlTestGuard::connection($settings, []);
            $this->assertSame($host === 'localhost' ? '127.0.0.1' : $host, $connection['host']);
            $this->assertNull($connection['url']);
        }
    }

    public function test_an_explicit_empty_password_is_different_from_a_missing_password(): void
    {
        $connection = AttendanceMySqlTestGuard::connection(array_replace($this->settings(), ['password' => '']), []);
        $this->assertSame('', $connection['password']);
    }

    public function test_application_database_name_is_rejected_even_with_test_prefix(): void
    {
        $this->expectException(RuntimeException::class);
        AttendanceMySqlTestGuard::connection($this->settings(), ['ATTENDCHAIN_M2_TEST']);
    }

    public function test_mismatched_server_identity_is_rejected_before_migrations(): void
    {
        $this->expectException(RuntimeException::class);
        AttendanceMySqlTestGuard::assertLocalServer('shared-server', 'local-xampp');
    }

    public function test_local_server_identity_is_case_insensitive(): void
    {
        AttendanceMySqlTestGuard::assertLocalServer('LOCAL-XAMPP', 'local-xampp');
        $this->addToAssertionCount(1);
    }

    private function database(): SQLiteConnection
    {
        return new SQLiteConnection(new PDO('sqlite::memory:'));
    }

    public function test_empty_database_is_allowed_without_modifying_it(): void
    {
        $database = $this->database();
        AttendanceMySqlTestGuard::assertEmptyDatabase($database);
        $this->assertSame([], $database->getSchemaBuilder()->getTableListing());
    }

    public function test_migrated_test_schema_with_only_lock_and_migration_rows_is_allowed(): void
    {
        $database = $this->database();
        $database->statement('CREATE TABLE attendance_windows (id INTEGER)');
        $database->statement('CREATE TABLE migrations (id INTEGER)');
        $database->statement('CREATE TABLE session_schedule_locks (id INTEGER)');
        $database->table('migrations')->insert(['id' => 1]);
        $database->table('session_schedule_locks')->insert(['id' => 1]);
        AttendanceMySqlTestGuard::assertEmptyDatabase($database);
        $this->assertSame(1, $database->table('session_schedule_locks')->count());
    }

    public function test_application_rows_are_rejected_without_deleting_them(): void
    {
        $database = $this->database();
        $database->statement('CREATE TABLE attendance_windows (id INTEGER)');
        $database->statement('CREATE TABLE users (id INTEGER)');
        $database->table('users')->insert(['id' => 1]);
        try {
            AttendanceMySqlTestGuard::assertEmptyDatabase($database);
            $this->fail('Expected populated-schema rejection.');
        } catch (RuntimeException) {
            $this->assertSame(1, $database->table('users')->count());
        }
    }

    public function test_unrecognised_nonempty_schema_is_rejected(): void
    {
        $database = $this->database();
        $database->statement('CREATE TABLE users (id INTEGER)');
        $this->expectException(RuntimeException::class);
        AttendanceMySqlTestGuard::assertEmptyDatabase($database);
    }

    public function test_guard_does_not_scan_other_schemas(): void
    {
        $database = $this->database();
        $database->statement("ATTACH DATABASE ':memory:' AS unrelated");
        $database->statement('CREATE TABLE unrelated.users (id INTEGER)');
        $database->statement('INSERT INTO unrelated.users VALUES (1)');
        AttendanceMySqlTestGuard::assertEmptyDatabase($database);
        $this->assertSame(1, (int) $database->selectOne('SELECT COUNT(*) AS total FROM unrelated.users')->total);
    }
}
