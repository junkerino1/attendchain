<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Secure Coding (BOLA / IDOR Mitigation)
 * Description: Authorization policy ensuring parent users can only access attendance, timetable,
 *              leave, and alert summaries of students explicitly linked to their account.
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\Student;
use App\Models\User;

class ParentStudentPolicy
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function viewPortal(User $user): bool
    {
        return $this->userAccessGateway->resolveRole($user) === 'parent';
    }

    public function viewChild(User $user, Student $student): bool
    {
        if ($this->userAccessGateway->resolveRole($user) !== 'parent') {
            return false;
        }

        return $this->userAccessGateway->isParentLinkedToStudent($user, $student->id);
    }
}
