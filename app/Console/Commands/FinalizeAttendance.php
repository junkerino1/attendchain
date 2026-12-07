<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Console\Commands;

use App\Services\Attendance\AttendanceLifecycleService;
use Illuminate\Console\Command;

class FinalizeAttendance extends Command
{
    protected $signature = 'attendance:finalize-expired';

    protected $description = 'Finalise only opened M2 windows at or after their persisted class end.';

    public function handle(AttendanceLifecycleService $attendance): int
    {
        $result = $attendance->finalizeExpired();
        $this->info('Finalised: '.$result['finalized'].'; blocked for review: '.$result['blocked']);

        return self::SUCCESS;
    }
}
