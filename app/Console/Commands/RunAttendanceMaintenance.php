<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Isolated scheduled-work entry point. */

namespace App\Console\Commands;

use App\Services\Attendance\AttendanceLeaveService;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceSampleDataService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RunAttendanceMaintenance extends Command
{
    protected $signature = 'attendance:maintain {--connection= : Explicit database connection} {--target= : Sample command target fingerprint}';

    protected $description = 'Run only M2 expiry and committed-leave maintenance; never notifications or M6 delivery.';

    public function handle(AttendanceLifecycleService $lifecycle, AttendanceLeaveService $leaves): int
    {
        $name = $this->option('connection');
        if (! is_string($name) || ! is_array(config('database.connections.'.$name))) {
            $this->error('An explicit configured connection is required.');

            return self::FAILURE;
        }

        return DB::usingConnection($name, function () use ($lifecycle, $leaves) {
            $target = app(AttendanceSampleDataService::class)->target();
            if (! hash_equals($target, (string) $this->option('target'))) {
                $this->error('Target fingerprint mismatch.');

                return self::FAILURE;
            }
            // File-backed lock is independent of shared database/cache/queue jobs.
            $lock = Cache::store('file')->lock('m2-maintenance-'.$target, 300);
            if (! $lock->get()) {
                $this->warn('M2 maintenance is already running.');

                return self::SUCCESS;
            }
            try {
                $closed = $lifecycle->finalizeExpired();
                $this->line(json_encode(['expiry' => $closed, 'leave_changes' => $leaves->reconcile(),
                    'external_delivery' => 'disabled', 'other_module_jobs' => false], JSON_THROW_ON_ERROR));
            } finally {
                $lock->release();
            }

            return self::SUCCESS;
        });
    }
}
