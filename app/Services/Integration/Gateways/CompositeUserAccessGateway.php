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
use App\Models\Teacher;
use App\Models\User;
use App\Services\Integration\AttendChainApiProxy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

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
        if ($this->apiProxy->isModuleHttpEnabled('user')) {
            $remote = $this->apiProxy->get('user', 'user_role', ['user_id' => $user->id]);
            if (is_array($remote) && ! empty($remote['role'])) {
                $this->lastSource = 'module7_api';

                return (string) $remote['role'];
            }
        }

        // Forward compatibility if Module 7 adds a `role` column on `users`.
        if (Schema::hasColumn('users', 'role') && ! empty($user->getAttribute('role'))) {
            $this->lastSource = 'users_table';

            return (string) $user->getAttribute('role');
        }

        $configuredRoles = (array) config('attendchain.demo_auth.roles', []);
        if (isset($configuredRoles[$user->email])) {
            $this->lastSource = 'config_fallback';

            return (string) $configuredRoles[$user->email];
        }

        if (Teacher::query()->where('user_id', $user->id)->exists()) {
            $this->lastSource = 'eloquent_teacher';

            return 'tutor';
        }

        if (Student::query()->where('user_id', $user->id)->exists()) {
            $this->lastSource = 'eloquent_student';

            return 'student';
        }

        $this->lastSource = 'config_fallback';

        return 'guest';
    }

    public function getLinkedStudentIds(User $parentUser): array
    {
        if ($this->apiProxy->isModuleHttpEnabled('user')) {
            $remote = $this->apiProxy->get('user', 'parent_links', ['parent_user_id' => $parentUser->id]);
            if (is_array($remote) && isset($remote['student_ids']) && is_array($remote['student_ids'])) {
                $this->lastSource = 'module7_api';

                return array_values(array_map('intval', $remote['student_ids']));
            }
        }

        $parentLinks = (array) config('attendchain.demo_auth.parent_links', []);
        $studentNumbers = $parentLinks[$parentUser->email] ?? [];

        if ($studentNumbers === []) {
            return [];
        }

        $this->lastSource = 'config_fallback';

        return Student::query()
            ->whereIn('student_number', $studentNumbers)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function isParentLinkedToStudent(User $parentUser, int $studentId): bool
    {
        if ($this->apiProxy->isModuleHttpEnabled('user')) {
            $remote = $this->apiProxy->get('user', 'verify_parent_link', [
                'parent_user_id' => $parentUser->id,
                'student_id' => $studentId,
            ]);
            if (is_array($remote) && array_key_exists('linked', $remote)) {
                $this->lastSource = 'module7_api';

                return (bool) $remote['linked'];
            }
        }

        return in_array($studentId, $this->getLinkedStudentIds($parentUser), true);
    }

    public function getLinkedParentsForStudent(Student $student): Collection
    {
        $parentLinks = (array) config('attendchain.demo_auth.parent_links', []);
        $matchedEmails = [];

        foreach ($parentLinks as $parentEmail => $studentNumbers) {
            if (in_array($student->student_number, (array) $studentNumbers, true)) {
                $matchedEmails[] = $parentEmail;
            }
        }

        if ($matchedEmails === []) {
            return collect();
        }

        return User::query()
            ->whereIn('email', $matchedEmails)
            ->get();
    }

    public function resolveUserByBearerToken(string $bearerToken): ?User
    {
        $tokens = (array) config('attendchain.demo_auth.api_tokens', []);
        $matchedEmail = null;

        foreach ($tokens as $knownToken => $email) {
            if (hash_equals((string) $knownToken, $bearerToken)) {
                $matchedEmail = (string) $email;
                break;
            }
        }

        if ($matchedEmail === null) {
            return null;
        }

        return User::query()->where('email', $matchedEmail)->first();
    }
}
