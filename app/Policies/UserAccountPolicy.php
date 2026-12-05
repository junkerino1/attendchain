<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking (Secure Coding - RBAC & BOLA)
 * Description: Laravel Policy enforcing object-level authorization for user management and parent-student linking.
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\User;

class UserAccountPolicy
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function viewAny(User $actor): bool
    {
        return $this->isAdmin($actor);
    }

    public function view(User $actor, User $target): bool
    {
        return $this->isAdmin($actor) || (int) $actor->id === (int) $target->id;
    }

    public function create(User $actor): bool
    {
        return $this->isAdmin($actor);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->isAdmin($actor) || (int) $actor->id === (int) $target->id;
    }

    public function updateStatus(User $actor, User $target): bool
    {
        return $this->isAdmin($actor);
    }

    public function resolveRole(User $actor, ?User $target = null): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        return $target !== null && (int) $actor->id === (int) $target->id;
    }

    public function createParentInvitation(User $actor, Student $student): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        return $this->userAccessGateway->resolveRole($actor) === 'student'
            && (int) $student->user_id === (int) $actor->id;
    }

    public function acceptParentInvitation(User $actor): bool
    {
        return $this->userAccessGateway->resolveRole($actor) === 'parent';
    }

    public function revokeParentInvitation(User $actor, ParentLinkInvitation $invitation): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        if ($invitation->created_by_user_id !== null && (int) $invitation->created_by_user_id === (int) $actor->id) {
            return true;
        }

        return $this->userAccessGateway->resolveRole($actor) === 'student'
            && $actor->student !== null
            && (int) $actor->student->id === (int) $invitation->student_id;
    }

    public function revokeParentLink(User $actor, Student $student, ?User $parentUser = null): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        $role = $this->userAccessGateway->resolveRole($actor);

        if ($role === 'student') {
            return (int) $student->user_id === (int) $actor->id;
        }

        if ($role === 'parent') {
            return $parentUser === null || (int) $parentUser->id === (int) $actor->id;
        }

        return false;
    }

    private function isAdmin(User $user): bool
    {
        return in_array($this->userAccessGateway->resolveRole($user), ['faculty_admin', 'admin'], true);
    }
}
