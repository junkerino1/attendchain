<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method product for validating and attaching Admin (Faculty Admin) account profiles.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning\Products;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Enums\UserRole;
use App\Models\Admin;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class AdminAccountProduct implements RoleAccountProductInterface
{
    public function role(): UserRole
    {
        return UserRole::Admin;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function validatePayload(array $payload): void
    {
        $errors = [];

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid email address is required for an administrator account.';
        }

        $staffNumber = strtoupper(trim((string) ($payload['staff_number'] ?? '')));
        if ($staffNumber === '') {
            $errors['staff_number'][] = 'The staff_number field is required when provisioning an administrator account.';
        } elseif (strlen($staffNumber) > 30 || ! preg_match('/^[A-Z0-9\-_]+$/', $staffNumber)) {
            $errors['staff_number'][] = 'The staff_number must be 1-30 uppercase alphanumeric, hyphen, or underscore characters.';
        } elseif (Admin::query()->where('staff_number', $staffNumber)->exists()) {
            $errors['staff_number'][] = 'The staff_number has already been assigned to another administrator.';
        }

        if (isset($payload['faculty_id']) && $payload['faculty_id'] !== '') {
            $facultyId = filter_var($payload['faculty_id'], FILTER_VALIDATE_INT);
            if ($facultyId === false || $facultyId <= 0) {
                $errors['faculty_id'][] = 'The faculty_id must be a positive integer when provided.';
            } elseif (! Faculty::query()->whereKey($facultyId)->exists()) {
                $errors['faculty_id'][] = 'The selected faculty_id does not exist.';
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
        $facultyId = isset($payload['faculty_id']) && $payload['faculty_id'] !== ''
            ? (int) $payload['faculty_id']
            : null;

        /** @var Admin $admin */
        $admin = $user->admin()->create([
            'staff_number' => strtoupper(trim((string) $payload['staff_number'])),
            'faculty_id' => $facultyId,
        ]);

        $admin->load(['faculty']);

        return $admin;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $user->loadMissing(['admin.faculty']);
        $admin = $user->admin;

        return [
            'profile_type' => 'admin',
            'canonical_role' => 'faculty_admin',
            'admin_id' => $admin?->id,
            'staff_number' => $admin?->staff_number,
            'faculty_id' => $admin?->faculty_id,
            'faculty_code' => $admin?->faculty?->code,
            'faculty_name' => $admin?->faculty?->name,
        ];
    }
}
