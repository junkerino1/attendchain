<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Console\Commands;

use App\Services\Attendance\AttendanceLeaveService;
use Illuminate\Console\Command;

class ReconcileAttendanceLeave extends Command
{
    protected $signature = 'attendance:reconcile-leave';

    protected $description = 'Reconcile committed approved M3 leave against existing finalised attendance only.';

    public function handle(AttendanceLeaveService $leaves): int
    {
        $this->info('Changed records: '.$leaves->reconcile());

        return self::SUCCESS;
    }
}
