<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance\Strategies;

use App\Contracts\Attendance\AttendanceCheckInStrategy;
use App\Models\AttendanceWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;

class PinCheckInStrategy implements AttendanceCheckInStrategy
{
    public function valid(AttendanceWindow $window, string $credential, CarbonImmutable $now): bool
    {
        return preg_match('/^[0-9]{6}$/D', $credential) === 1
            && $window->pin_hash !== null && Hash::check($credential, $window->pin_hash);
    }
}
