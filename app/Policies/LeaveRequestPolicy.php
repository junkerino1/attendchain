<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Secure Coding - RBAC & BOLA)
 * Description: Authorization policy for LeaveRequest enforcing strict object-level access
 *              control for Students (own requests), Linked Parents, Course Tutors, and Faculty Admins.
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\Tutor;
use App\Models\User;

class LeaveRequestPolicy
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function viewAny(User $user): bool
    {
        return in_array(
            $this->userAccessGateway->resolveRole($user),
            ['faculty_admin', 'admin', 'tutor', 'student', 'parent', 'internal_service'],
            true
        );
    }

    public function view(User $user, LeaveRequest $leaveRequest): bool
    {
        $role = $this->userAccessGateway->resolveRole($user);

        if (in_array($role, ['faculty_admin', 'admin', 'internal_service'], true)) {
            return true;
        }

        if ($role === 'student') {
            $leaveRequest->loadMissing('student');

            return $leaveRequest->student !== null
                && (int) $leaveRequest->student->user_id === (int) $user->id;
        }

        if ($role === 'parent') {
            return $this->userAccessGateway->isParentLinkedToStudent($user, (int) $leaveRequest->student_id);
        }

        if ($role === 'tutor') {
            $tutor = Tutor::query()->where('user_id', $user->id)->first();
            if ($tutor === null) {
                return false;
            }

            if ($leaveRequest->course_offering_id !== null) {
                return $tutor->classes()
                    ->where('course_offering_id', $leaveRequest->course_offering_id)
                    ->exists();
            }

            // If leave is general (no specific course_offering_id), check if student is in any group taught by this tutor
            return Student::query()
                ->whereKey($leaveRequest->student_id)
                ->whereHas('academicGroups.classes', function ($q) use ($tutor): void {
                    $q->where('tutor_id', $tutor->id);
                })
                ->exists();
        }

        return false;
    }

    public function create(User $user, ?Student $targetStudent = null): bool
    {
        $role = $this->userAccessGateway->resolveRole($user);

        if (in_array($role, ['faculty_admin', 'admin'], true)) {
            return true;
        }

        if ($role !== 'student') {
            return false;
        }

        if ($targetStudent === null) {
            return Student::query()->where('user_id', $user->id)->exists();
        }

        // Strict BOLA defense: a student can ONLY submit leave for their own linked Student record
        return (int) $targetStudent->user_id === (int) $user->id;
    }

    public function cancel(User $user, LeaveRequest $leaveRequest): bool
    {
        $role = $this->userAccessGateway->resolveRole($user);

        if (in_array($role, ['faculty_admin', 'admin'], true)) {
            return true;
        }

        if ($role === 'student') {
            $leaveRequest->loadMissing('student');

            return $leaveRequest->student !== null
                && (int) $leaveRequest->student->user_id === (int) $user->id;
        }

        return false;
    }

    public function review(User $user, ?LeaveRequest $leaveRequest = null): bool
    {
        return in_array($this->userAccessGateway->resolveRole($user), ['faculty_admin', 'admin'], true);
    }
}
