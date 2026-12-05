<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method product for validating and provisioning Parent accounts with optional initial student links.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning\Products;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ParentAccountProduct implements RoleAccountProductInterface
{
    public function role(): UserRole
    {
        return UserRole::Parent;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function validatePayload(array $payload): void
    {
        $errors = [];

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid email address is required for a parent account.';
        }

        if (array_key_exists('student_ids', $payload) && $payload['student_ids'] !== null) {
            if (! is_array($payload['student_ids'])) {
                $errors['student_ids'][] = 'The student_ids field must be an array of student IDs.';
            } else {
                $normalizedIds = [];
                foreach ($payload['student_ids'] as $rawId) {
                    $parsed = filter_var($rawId, FILTER_VALIDATE_INT);
                    if ($parsed === false || $parsed <= 0) {
                        $errors['student_ids'][] = 'All entries in student_ids must be positive integers.';
                        break;
                    }
                    $normalizedIds[] = (int) $parsed;
                }

                $uniqueIds = array_values(array_unique($normalizedIds));
                if ($uniqueIds !== [] && ! isset($errors['student_ids'])) {
                    $existingCount = Student::query()->whereIn('id', $uniqueIds)->count();
                    if ($existingCount !== count($uniqueIds)) {
                        $errors['student_ids'][] = 'One or more specified student_ids do not exist.';
                    }
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function attachProfile(User $user, array $payload): ?Model
    {
        $studentIds = $payload['student_ids'] ?? [];
        if (is_array($studentIds) && $studentIds !== []) {
            $uniqueIds = array_values(array_unique(array_map('intval', $studentIds)));
            $user->children()->syncWithoutDetaching($uniqueIds);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $user->loadMissing(['children:id,student_number']);
        $linkedIds = $user->children
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        return [
            'profile_type' => 'parent',
            'linked_student_ids' => $linkedIds,
            'linked_students_count' => count($linkedIds),
        ];
    }
}
