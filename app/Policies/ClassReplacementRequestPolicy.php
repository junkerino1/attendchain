<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Secure Coding - RBAC & BOLA)
 * Description: Authorization policy for ClassReplacementRequest enforcing tutor ownership
 *              for submissions/cancellations and Faculty Admin authority for approvals/rejections.
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\Student;
use App\Models\Tutor;
use App\Models\User;

class ClassReplacementRequestPolicy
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

    public function view(User $user, ClassReplacementRequest $replacementRequest): bool
    {
        $role = $this->userAccessGateway->resolveRole($user);

        if (in_array($role, ['faculty_admin', 'admin', 'internal_service'], true)) {
            return true;
        }

        if ($role === 'tutor') {
            $replacementRequest->loadMissing('tutor');

            return $replacementRequest->tutor !== null
                && (int) $replacementRequest->tutor->user_id === (int) $user->id;
        }

        if ($role === 'student') {
            $student = Student::query()->where('user_id', $user->id)->first();
            if ($student === null || $replacementRequest->course_offering_id === null) {
                return false;
            }

            return $student->academicGroups()
                ->whereHas('classes', function ($q) use ($replacementRequest): void {
                    $q->where('course_offering_id', $replacementRequest->course_offering_id);
                })
                ->exists();
        }

        if ($role === 'parent') {
            $linkedStudentIds = $this->userAccessGateway->getLinkedStudentIds($user);
            if ($linkedStudentIds === [] || $replacementRequest->course_offering_id === null) {
                return false;
            }

            return Student::query()
                ->whereIn('id', $linkedStudentIds)
                ->whereHas('academicGroups.classes', function ($q) use ($replacementRequest): void {
                    $q->where('course_offering_id', $replacementRequest->course_offering_id);
                })
                ->exists();
        }

        return false;
    }

    public function create(User $user, ?ClassSession $classSession = null): bool
    {
        $role = $this->userAccessGateway->resolveRole($user);

        if (in_array($role, ['faculty_admin', 'admin'], true)) {
            return true;
        }

        if ($role !== 'tutor') {
            return false;
        }

        $tutor = Tutor::query()->where('user_id', $user->id)->first();
        if ($tutor === null) {
            return false;
        }

        if ($classSession === null) {
            return true;
        }

        $classSession->loadMissing('timetableSlot.class');
        $teachingClass = $classSession->timetableSlot?->class;

        return $teachingClass !== null && (int) $teachingClass->tutor_id === (int) $tutor->id;
    }

    public function cancel(User $user, ClassReplacementRequest $replacementRequest): bool
    {
        $role = $this->userAccessGateway->resolveRole($user);

        if (in_array($role, ['faculty_admin', 'admin'], true)) {
            return true;
        }

        if ($role === 'tutor') {
            $replacementRequest->loadMissing('tutor');

            return $replacementRequest->tutor !== null
                && (int) $replacementRequest->tutor->user_id === (int) $user->id;
        }

        return false;
    }

    public function review(User $user, ?ClassReplacementRequest $replacementRequest = null): bool
    {
        return in_array($this->userAccessGateway->resolveRole($user), ['faculty_admin', 'admin'], true);
    }
}
