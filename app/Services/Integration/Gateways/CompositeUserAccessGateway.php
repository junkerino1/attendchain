<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 & Secure Coding Integration
 * Description: Composite gateway resolving user roles, parent-student link authorization, and API tokens.
 *              Supports Module 7 REST API when enabled and falls back safely to Eloquent + config mapping.
 */

namespace App\Services\Integration\Gateways;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\Student;
use App\Models\User;
use App\Services\Integration\AttendChainApiProxy;
use Illuminate\Support\Collection;

class CompositeUserAccessGateway implements UserAccessGatewayInterface
{
    private string $lastSource = 'config_fallback';

    public function __construct(
        private readonly AttendChainApiProxy $apiProxy
    ) {
    }

    public function sourceName(): string
    {
        return $this->lastSource;
    }

    public function resolveRole(User $user): string
    {
        $this->lastSource = 'users_table';
        $role = $user->getRawOriginal('role');
        return $role === 'admin' ? 'faculty_admin' : (in_array($role, ['student', 'tutor', 'parent'], true) ? $role : 'guest');
    }

    public function getLinkedStudentIds(User $parentUser): array
    {
        $this->lastSource = 'parent_student';
        return $parentUser->children()->pluck('students.id')->map(fn ($id) => (int) $id)->all();
    }

    public function isParentLinkedToStudent(User $parentUser, int $studentId): bool
    {
        return in_array($studentId, $this->getLinkedStudentIds($parentUser), true);
    }

    public function getLinkedParentsForStudent(Student $student): Collection
    {
        return $student->parents()->where('role', 'parent')->where('status', 'active')->get();
    }

    public function resolveUserByBearerToken(string $bearerToken): ?User
    {
        $user = preg_match('/^[a-f0-9]{64}$/D', $bearerToken)
            ? User::where('api_token_hash', hash('sha256', $bearerToken))->first()
            : app(\App\Services\ApiJwt::class)->user($bearerToken);
        return $user && $user->getRawOriginal('status') === 'active'
            && \App\Enums\UserRole::tryFrom((string) $user->getRawOriginal('role')) ? $user : null;
    }
}
