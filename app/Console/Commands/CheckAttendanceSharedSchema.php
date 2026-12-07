<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Read-only deployment preflight. */

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;
use Throwable;

class CheckAttendanceSharedSchema extends Command
{
    protected $signature = 'attendance:check-shared-schema';

    protected $description = 'Read-only M2 foreign-key and schema preflight using separate shared credentials.';

    public function handle(): int
    {
        foreach (['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD'] as $suffix) {
            $value = env('M2_SHARED_MYSQL_'.$suffix);
            if (! is_string($value) || trim($value) === '') {
                $this->error('Shared verification requires all M2_SHARED_MYSQL_* settings; no empty password is inferred.');

                return self::FAILURE;
            }
        }
        try {
            $pdo = new PDO('mysql:host='.env('M2_SHARED_MYSQL_HOST').';port='.env('M2_SHARED_MYSQL_PORT')
                .';dbname='.env('M2_SHARED_MYSQL_DATABASE').';charset=utf8mb4',
                env('M2_SHARED_MYSQL_USERNAME'), env('M2_SHARED_MYSQL_PASSWORD'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
            $pdo->exec('START TRANSACTION READ ONLY');
            $version = $pdo->query('SELECT VERSION()')->fetchColumn();
            $this->info('Read-only shared connection established. Server version: '.$version);
            $column = $pdo->prepare('SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
            $table = $pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $index = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=? AND SEQ_IN_INDEX=1');
            $compatible = true;
            foreach (['users', 'tutors', 'faculties', 'students', 'student_group', 'academic_groups', 'class_sessions', 'leave_requests'] as $name) {
                $column->execute([$name, 'id']);
                $metadata = $column->fetch(PDO::FETCH_ASSOC);
                $table->execute([$name]);
                $engine = $table->fetchColumn();
                $index->execute([$name, 'id']);
                $ok = $metadata && strtolower($metadata['COLUMN_TYPE']) === 'bigint unsigned'
                    && $metadata['COLUMN_KEY'] === 'PRI' && $engine === 'InnoDB' && (int) $index->fetchColumn() > 0;
                $compatible = $compatible && $ok;
                $this->line($name.'.id: '.($ok ? 'compatible unsigned BIGINT primary key / InnoDB / indexed' : 'REQUIRES OWNER REVIEW'));
            }
            foreach (['attendance_windows', 'attendance_records', 'attendance_record_changes', 'attendance_pin_attempts'] as $name) {
                $table->execute([$name]);
                $this->line($name.': '.($table->fetchColumn() === false ? 'absent; not deployed' : 'exists; inspect before migration'));
            }
            $this->line('Default connection remains: '.config('database.default'));
            $this->line('API_JWT_SECRET: '.(is_string(config('services.api_jwt_secret')) && trim(config('services.api_jwt_secret')) !== '' ? 'configured' : 'not configured'));
            $pdo->rollBack();
            $this->warn('No remote schema or records changed. Migration execution still requires separate approval.');

            return $compatible ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->error('Read-only shared schema verification failed. Check secure local credentials/network; private driver details were suppressed.');

            return self::FAILURE;
        }
    }
}
