<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Explicit read-only SQL export command. */

namespace App\Console\Commands;

use App\Services\Attendance\AttendanceSampleDataService;
use App\Services\Attendance\AttendanceSampleSqlExporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExportAttendanceSamples extends Command
{
    protected $signature = 'attendance:export-samples {--connection=} {--target=} {--output= : New SQL output file; existing files are never overwritten}';

    protected $description = 'Export labelled M2 sample rows only, excluding users, credentials and real action history.';

    public function handle(AttendanceSampleSqlExporter $exporter): int
    {
        $name = $this->option('connection');
        $output = $this->option('output');
        if (! is_string($name) || ! is_array(config('database.connections.'.$name)) || ! is_string($output) || ! str_ends_with($output, '.sql')) {
            $this->error('Explicit connection, exact target and a new .sql output path are required.');

            return self::FAILURE;
        }
        try {
            $sql = DB::usingConnection($name, function () use ($exporter) {
                abort_unless(hash_equals(app(AttendanceSampleDataService::class)->target(), (string) $this->option('target')), 403);
                $db = DB::connection();
                if ($db->getDriverName() === 'mysql' && $db->transactionLevel() === 0) {
                    $db->statement('SET TRANSACTION READ ONLY');
                }
                $db->beginTransaction();
                try {
                    return $exporter->sql();
                } finally {
                    $db->rollBack();
                }
            });
            $stream = @fopen($output, 'xb');
            if ($stream === false) {
                $this->error('Output must be a new writable file; no overwrite performed.');

                return self::FAILURE;
            }
            try {
                if (fwrite($stream, $sql) !== strlen($sql)) {
                    throw new \RuntimeException('Incomplete export.');
                }
            } finally {
                fclose($stream);
            }
            $this->info('M2 sample SQL exported. SHA-256: '.hash('sha256', $sql));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Export refused or failed; no database writes performed. Private details suppressed.');

            return self::FAILURE;
        }
    }
}
