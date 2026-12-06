<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Policies;

use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\Attendance\AttendanceEligibilityService;

class AttendanceWindowPolicy
{
    public function __construct(private readonly AttendanceEligibilityService $eligibility) {}

    public function viewSession(User $actor, ClassSession $session): bool
    {
        $window = AttendanceWindow::where('class_session_id', $session->id)->first();
        if ($actor->getRawOriginal('role') === 'admin' && $window !== null) {
            $facultyId = $actor->admin?->faculty_id;

            return $facultyId !== null && $window->records()->where('academic_snapshot->course_faculty_id', $facultyId)->exists();
        }
        if ($this->eligibility->assignedTutor($actor, $session) || $this->eligibility->adminCanView($actor, $session)) {
            return true;
        }
        if ($actor->getRawOriginal('role') === 'tutor') {
            return $window !== null && (int) $window->assigned_tutor_user_id === (int) $actor->id;
        }
        if ($actor->getRawOriginal('role') !== 'student' || $actor->student === null) {
            return false;
        }

        return $window?->roster_frozen_at !== null
            ? $window->records()->forStudent($actor->student->id)->exists()
            : $this->eligibility->studentEligible($actor, $session);
    }

    public function viewRoster(User $actor, ClassSession $session): bool
    {
        return in_array($actor->getRawOriginal('role'), ['tutor', 'admin'], true)
            && $this->viewSession($actor, $session);
    }

    public function open(User $actor, ClassSession $session): bool
    {
        return $this->eligibility->assignedTutor($actor, $session);
    }

    /** Only tutors have an existing management entitlement. Admin writes need an M7-owner decision. */
    public function manage(User $actor, ClassSession $session, AttendanceWindow $window): bool
    {
        return $actor->getRawOriginal('role') === 'tutor'
            && ($this->eligibility->assignedTutor($actor, $session) || (int) $window->assigned_tutor_user_id === (int) $actor->id);
    }
}
