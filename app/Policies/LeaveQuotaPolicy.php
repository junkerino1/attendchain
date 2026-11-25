<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Secure Coding - RBAC & BOLA)
 * Description: Authorization policy for LeaveQuota controlling read access to student quota
 *              ledgers and restricting policy mutations strictly to Faculty Admins.
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\LeaveQuota;
use App\Models\Student;
use App\Models\User;

class LeaveQuotaPolicy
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

    public function viewStudentQuota(User $user, Student $student): bool
    {
        $role = $this->userAccessGateway->resolveRole($user);

        if (in_array($role, ['faculty_admin', 'admin', 'tutor', 'internal_service'], true)) {
            return true;
        }

        if ($role === 'student') {
            return (int) $student->user_id === (int) $user->id;
        }

        if ($role === 'parent') {
            return $this->userAccessGateway->isParentLinkedToStudent($user, $student->id);
        }

        return false;
    }

    public function manage(User $user, ?LeaveQuota $leaveQuota = null): bool
    {
        return in_array($this->userAccessGateway->resolveRole($user), ['faculty_admin', 'admin'], true);
    }
}
