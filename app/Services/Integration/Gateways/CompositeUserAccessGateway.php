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

    private bool $resolvingRemote = false;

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
        if (! $this->resolvingRemote && $this->apiProxy->isModuleHttpEnabled('user')) {
            $this->resolvingRemote = true;
            try {
                $remote = $this->apiProxy->get('user', 'user_role', ['user_id' => $user->id]);
            } finally {
                $this->resolvingRemote = false;
            }

            if (is_array($remote)) {
                $raw = $remote['canonical_role'] ?? $remote['role'] ?? null;
                if (is_string($raw)) {
                    $normalized = strtolower(trim($raw));
                    if ($normalized === 'admin') {
                        $normalized = 'faculty_admin';
                    }

                    if (in_array($normalized, ['faculty_admin', 'student', 'tutor', 'parent', 'guest'], true)) {
                        $this->lastSource = 'module7_api';

                        return $normalized;
                    }
                }
            }
        }

        $this->lastSource = 'users_table';
        $role = $user->getRawOriginal('role');
        return $role === 'admin' ? 'faculty_admin' : (in_array($role, ['student', 'tutor', 'parent'], true) ? $role : 'guest');
    }

    public function getLinkedStudentIds(User $parentUser): array
    {
        if (! $this->resolvingRemote && $this->apiProxy->isModuleHttpEnabled('user')) {
            $this->resolvingRemote = true;
            try {
                $remote = $this->apiProxy->get('user', 'parent_links', ['parent_user_id' => $parentUser->id]);
            } finally {
                $this->resolvingRemote = false;
            }

            $ids = is_array($remote) ? ($remote['linked_student_ids'] ?? $remote['student_ids'] ?? null) : null;
            if (is_array($ids)) {
                $this->lastSource = 'module7_api';

                return array_values(array_map('intval', $ids));
            }
        }

        $this->lastSource = 'parent_student';
        return $parentUser->children()->pluck('students.id')->map(fn ($id) => (int) $id)->all();
    }

    public function isParentLinkedToStudent(User $parentUser, int $studentId): bool
    {
        if (! $this->resolvingRemote && $this->apiProxy->isModuleHttpEnabled('user')) {
            $this->resolvingRemote = true;
            try {
                $remote = $this->apiProxy->get('user', 'verify_parent_link', [
                    'parent_user_id' => $parentUser->id,
                    'student_id' => $studentId,
                ]);
            } finally {
                $this->resolvingRemote = false;
            }

            if (is_array($remote) && array_key_exists('linked', $remote)) {
                $this->lastSource = 'module7_api';

                return (bool) $remote['linked'];
            }
        }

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
