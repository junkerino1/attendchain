<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Providers;

use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\AttendanceWindowPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AttendanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(AttendanceWindow::class, AttendanceWindowPolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
    }
}
