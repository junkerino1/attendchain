<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\ClassSession;

class ClassSessionLock
{
    /** Consistent lock order across opening, check-in, closure, correction and leave reconciliation. */
    public static function acquire(int $sessionId): ClassSession
    {
        return ClassSession::whereKey($sessionId)->lockForUpdate()->firstOrFail();
    }
}
