<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Guarded demonstration import command. */

namespace App\Console\Commands;

use App\Models\AcademicTerm;
use App\Services\Attendance\AttendanceSampleDataService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class GenerateAttendanceSamples extends Command
{
    protected $signature = 'attendance:sample-data
        {--connection= : Explicit configured connection name; no default fallback}
        {--term= : Existing term ID; defaults to the single current published term}
        {--from-week=1} {--to-week= : Defaults to current academic progress} {--reference= : Optional historical ISO date}
        {--run= : Stable UUID for this generation run}
        {--target= : Exact target fingerprint from preview}
        {--plan-hash= : Exact plan hash from preview}
        {--demo-database : Operator confirms this is a demonstration database}
        {--apply : Insert or withdraw; omitted means read-only preview}
        {--withdraw : Suspend this generated run; preserve all history}';

    protected $description = 'Preview or explicitly apply identifiable timetable-based M2 demonstration data.';

    public function handle(AttendanceSampleDataService $samples): int
    {
        $connection = $this->option('connection');
        if (! is_string($connection) || ! is_array(config('database.connections.'.$connection))) {
            $this->error('An explicit existing --connection is required.');

            return self::FAILURE;
        }
        try {
            $result = DB::usingConnection($connection, function () use ($samples) {
                if ($this->option('withdraw')) {
                    abort_unless($this->option('demo-database') || ! $this->option('apply'), 403);

                    return $samples->withdraw((string) $this->option('run'), (string) $this->option('target'), (bool) $this->option('apply'));
                }
                $termId = $this->option('term');
                if ($termId === null) {
                    $now = DB::getDriverName() === 'mysql'
                        ? CarbonImmutable::parse(DB::selectOne('SELECT UTC_TIMESTAMP() utc_now')->utc_now, 'UTC')
                        : CarbonImmutable::now('UTC');
                    $day = $now->setTimezone('Asia/Kuala_Lumpur')->toDateString();
                    $terms = AcademicTerm::whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)
                        ->whereHas('timetables', fn ($q) => $q->where('status', 'published'))->pluck('id');
                    abort_unless($terms->count() === 1, 409, 'Select an explicit term when the current published term is ambiguous or absent.');
                    $termId = $terms->first();
                }
                $arguments = [(int) $termId, (int) $this->option('from-week'),
                    $this->option('to-week') === null ? null : (int) $this->option('to-week'), $this->option('reference') === null ? null : (string) $this->option('reference')];
                if ($this->option('apply')) {
                    return $samples->generate(...[...$arguments, (string) $this->option('run'),
                        (string) $this->option('target'), (string) $this->option('plan-hash'), (bool) $this->option('demo-database')]);
                }
                $db = DB::connection();
                // Server-enforced read-only shared dry-run, not just an application convention.
                if ($db->getDriverName() === 'mysql' && $db->transactionLevel() === 0) {
                    $db->statement('SET TRANSACTION READ ONLY');
                }
                $db->beginTransaction();
                try {
                    return $samples->plan(...$arguments)['summary'];
                } finally {
                    $db->rollBack();
                }
            });
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Sample operation refused or rolled back ('.class_basename($exception).'). Check term/week/reference, configured timestamp semantics, target/plan hashes, tutor/roster integrity and demonstration confirmation. Private database details suppressed.');

            return self::FAILURE;
        }
    }
}
