<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\ClassSession;
use App\Models\StudentGroup;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AttendanceEligibilityService
{
    public const RELATIONS = [
        'timetableSlot.timetable.academicTerm', 'timetableSlot.class.courseOffering.course',
        'timetableSlot.class.tutor', 'timetableSlot.class.academicGroups',
    ];

    public function assertAcademicSession(ClassSession $session): void
    {
        $session->loadMissing(self::RELATIONS);
        $slot = $session->timetableSlot;
        abort_unless($slot?->timetable?->status === 'published', 409, 'Attendance requires a published timetable.');
        abort_if($session->status === 'cancelled', 409, 'Attendance is unavailable for a cancelled academic session.');
        $term = $slot->timetable->academicTerm;
        $date = substr((string) $session->getRawOriginal('session_date'), 0, 10);
        if ($term === null || $date < $term->start_date->toDateString() || $date > $term->end_date->toDateString()) {
            throw ValidationException::withMessages(['session' => 'Session date is outside its academic term.']);
        }
        $termId = $slot->timetable->academic_term_id;
        if ($slot->class?->courseOffering?->academic_term_id !== $termId
            || $slot->class->academicGroups->contains(fn ($group) => $group->academic_term_id !== $termId)) {
            throw ValidationException::withMessages(['session' => 'Class, groups and timetable must belong to the same academic term.']);
        }
    }

    public function assignedTutor(User $actor, ClassSession $session): bool
    {
        $session->loadMissing('timetableSlot.class');

        return $actor->getRawOriginal('role') === 'tutor' && $actor->tutor !== null
            && (int) $actor->tutor->id === (int) $session->timetableSlot?->class?->tutor_id;
    }

    /** Resolve membership from existing academic data; no new enrolment authority is invented. */
    public function roster(ClassSession $session): Collection
    {
        $this->assertAcademicSession($session);
        $slot = $session->timetableSlot;
        $groupIds = $slot->class->academicGroups->modelKeys();
        $memberships = StudentGroup::query()->with(['student', 'academicGroup.cohort.programme'])
            ->whereIn('academic_group_id', $groupIds)->orderBy('id')->get();
        // foreach ($memberships as $membership) {
        //     if ($membership->student === null || $membership->academicGroup?->cohort?->programme === null
        //         || (int) $membership->academic_term_id !== (int) $slot->timetable->academic_term_id
        //         || (int) $membership->student->cohort_id !== (int) $membership->academicGroup->cohort_id) {
        //         throw ValidationException::withMessages(['session' => 'A roster membership has inconsistent term or cohort data.']);
        //     }
        // }

        return $memberships->unique('student_id')->values();
    }

    public function studentEligible(User $actor, ClassSession $session): bool
    {
        return $actor->getRawOriginal('role') === 'student' && $actor->student !== null
            && $this->roster($session)->contains('student_id', $actor->student->id);
    }

    public function adminCanView(User $actor, ClassSession $session): bool
    {
        $session->loadMissing('timetableSlot.class.courseOffering.course');
        $facultyId = $actor->admin?->faculty_id;

        return $actor->getRawOriginal('role') === 'admin' && $facultyId !== null
            && (int) $facultyId === (int) $session->timetableSlot?->class?->courseOffering?->course?->faculty_id;
    }
}
