<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AttendanceRecordPolicy
{
    public function __construct(private readonly AttendanceWindowPolicy $windows) {}

    public function view(User $actor, AttendanceRecord $record): bool
    {
        if ($actor->getRawOriginal('role') === 'student') {
            return $actor->student !== null && (int) $record->student_id === (int) $actor->student->id;
        }
        if ($actor->getRawOriginal('role') === 'parent') {
            return Gate::forUser($actor)->allows('viewChild', $record->student);
        }

        return $this->windows->viewRoster($actor, $record->classSession);
    }

    // Scoped viewing does not grant Faculty Admin management permission.
    public function update(User $actor, AttendanceRecord $record): bool
    {
        return $this->windows->manage($actor, $record->classSession, $record->window);
    }

    public function verify(User $actor, AttendanceRecord $record): bool
    {
        return $this->windows->manage($actor, $record->classSession, $record->window);
    }
}
