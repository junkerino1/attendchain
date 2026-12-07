<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Enums;

enum AttendanceVerificationStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
}
