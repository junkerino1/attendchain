<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    public function __construct(private readonly AttendanceWindowPolicy $windows) {}

    public function view(User $actor, AttendanceRecord $record): bool
    {
        if ($actor->getRawOriginal('role') === 'student') {
            return $actor->student !== null && (int) $record->student_id === (int) $actor->student->id;
        }

        return $this->windows->viewRoster($actor, $record->classSession);
    }

    // No verified admin write entitlement exists yet. Phase 1 exposes no mutation of records.
    public function update(User $actor, AttendanceRecord $record): bool
    {
        return false;
    }

    public function verify(User $actor, AttendanceRecord $record): bool
    {
        return false;
    }
}
