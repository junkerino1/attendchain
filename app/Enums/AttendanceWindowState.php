<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Enums;

enum AttendanceWindowState: string
{
    case NotOpened = 'not_opened';
    case Open = 'open';
    case Closed = 'closed';
}
