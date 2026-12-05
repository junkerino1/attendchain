<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Laravel Policy restricting audit log inspection, verification, and AI
 *              summarization strictly to Faculty Administrators while allowing authenticated
 *              principals to submit new audit events.
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\Log;
use App\Models\User;

class AuditLogPolicy
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function viewAny(User $user): bool
    {
        return $this->isFacultyAdmin($user);
    }

    public function view(User $user, Log $log): bool
    {
        return $this->isFacultyAdmin($user);
    }

    public function create(User $user): bool
    {
        return in_array(
            $this->userAccessGateway->resolveRole($user),
            ['faculty_admin', 'tutor', 'student', 'parent'],
            true
        );
    }

    public function verify(User $user, ?Log $log = null): bool
    {
        return $this->isFacultyAdmin($user);
    }

    public function summarize(User $user, Log $log): bool
    {
        return $this->isFacultyAdmin($user);
    }

    public function anchor(User $user, Log $log): bool
    {
        return $this->isFacultyAdmin($user);
    }

    public function export(User $user): bool
    {
        return $this->isFacultyAdmin($user);
    }

    private function isFacultyAdmin(User $user): bool
    {
        return $this->userAccessGateway->resolveRole($user) === 'faculty_admin';
    }
}
