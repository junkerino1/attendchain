<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\SQLiteConnection;
use RuntimeException;

class AttendanceMySqlTestGuard
{
    /** Validate before opening a connection. Never inherit a shared DB_URL or application credentials. */
    public static function connection(array $settings, array $applicationDatabases): array
    {
        foreach (['host', 'database', 'username'] as $key) {
            if (! is_string($settings[$key] ?? null) || trim($settings[$key]) === '') {
                throw new RuntimeException('Missing isolated M2 MySQL test configuration.');
            }
        }
        $host = strtolower(trim($settings['host']));
        if (! in_array($host, ['127.0.0.1', '::1', 'localhost'], true)) {
            throw new RuntimeException('M2 database mutation tests require a loopback host; shared remote hosts are prohibited.');
        }
        // Avoid DNS resolving localhost to an unexpected machine.
        $host = $host === 'localhost' ? '127.0.0.1' : $host;
        if (! preg_match('/^attendchain_m2_test(?:_[a-zA-Z0-9]+)*$/D', $settings['database'])) {
            throw new RuntimeException('M2 tests require a dedicated attendchain_m2_test schema.');
        }
        foreach ($applicationDatabases as $database) {
            if (is_string($database) && strcasecmp($database, $settings['database']) === 0) {
                throw new RuntimeException('Refusing to use an application database for M2 verification.');
            }
        }
        if (! array_key_exists('password', $settings) || ! is_string($settings['password'])) {
            throw new RuntimeException('An explicit M2 MySQL test password is required; empty passwords are never inferred.');
        }
        $port = $settings['port'] ?? null;
        if (! ctype_digit((string) $port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('The local MySQL test port is invalid.');
        }

        return [
            'driver' => 'mysql', 'host' => $host, 'port' => (int) $port,
            'database' => $settings['database'], 'username' => $settings['username'],
            'password' => $settings['password'], 'url' => null,
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '', 'strict' => true, 'options' => [\PDO::ATTR_TIMEOUT => 3],
        ];
    }

    public static function assertLocalServer(string $serverHostname, string $localHostname): void
    {
        if ($localHostname === '' || strcasecmp(rtrim($serverHostname, '.'), rtrim($localHostname, '.')) !== 0) {
            throw new RuntimeException('MySQL server identity does not match this local XAMPP machine; tests cannot migrate it.');
        }
    }

    /** Permit only an empty schema or a previously migrated test schema with no fixture/application rows. */
    public static function assertEmptyDatabase(Connection $connection): void
    {
        $schema = $connection->getSchemaBuilder();
        $schemaName = $connection instanceof SQLiteConnection ? 'main' : $connection->getDatabaseName();
        $tables = $schema->getTableListing($schemaName, false);
        if ($tables !== [] && ! $schema->hasTable('attendance_windows')) {
            throw new RuntimeException('Nonempty schema without M2 tables requires inspection before test migrations.');
        }
        foreach ($tables as $table) {
            if ($table === 'migrations') {
                continue;
            }
            // M1's migration intentionally provisions this one infrastructure lock row.
            if ($table === 'session_schedule_locks') {
                if ($connection->table($table)->count() > 1 || $connection->table($table)->where('id', '!=', 1)->exists()) {
                    throw new RuntimeException('Unexpected data in the M2 test schema.');
                }

                continue;
            }
            if ($connection->table($table)->exists()) {
                throw new RuntimeException('M2 test schema contains application or fixture data; no migrations will run.');
            }
        }
    }
}
