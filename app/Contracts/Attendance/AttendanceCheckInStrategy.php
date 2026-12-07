<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Contracts\Attendance;

use App\Models\AttendanceWindow;
use Carbon\CarbonImmutable;

interface AttendanceCheckInStrategy
{
    public function valid(AttendanceWindow $window, string $credential, CarbonImmutable $now): bool;
}
