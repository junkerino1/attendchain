<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method product for validating and attaching Tutor account profiles.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning\Products;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Enums\UserRole;
use App\Models\Faculty;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TutorAccountProduct implements RoleAccountProductInterface
{
    public function role(): UserRole
    {
        return UserRole::Tutor;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function validatePayload(array $payload): void
    {
        $errors = [];

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid email address is required for a tutor account.';
        }

        $staffNumber = strtoupper(trim((string) ($payload['staff_number'] ?? '')));
        if ($staffNumber === '') {
            $errors['staff_number'][] = 'The staff_number field is required when provisioning a tutor account.';
        } elseif (strlen($staffNumber) > 30 || ! preg_match('/^[A-Z0-9\-_]+$/', $staffNumber)) {
            $errors['staff_number'][] = 'The staff_number must be 1-30 uppercase alphanumeric, hyphen, or underscore characters.';
        } elseif (Tutor::query()->where('staff_number', $staffNumber)->exists()) {
            $errors['staff_number'][] = 'The staff_number has already been assigned to another tutor.';
        }

        $facultyId = filter_var($payload['faculty_id'] ?? null, FILTER_VALIDATE_INT);
        if ($facultyId === false || $facultyId <= 0) {
            $errors['faculty_id'][] = 'A valid faculty_id is required when provisioning a tutor account.';
        } elseif (! Faculty::query()->whereKey($facultyId)->exists()) {
            $errors['faculty_id'][] = 'The selected faculty_id does not exist.';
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
        $tutor = Tutor::query()->create([
            'user_id' => $user->id,
            'faculty_id' => (int) $payload['faculty_id'],
            'staff_number' => strtoupper(trim((string) $payload['staff_number'])),
        ]);

        $tutor->load(['faculty']);

        return $tutor;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $user->loadMissing(['tutor.faculty']);
        $tutor = $user->tutor;

        return [
            'profile_type' => 'tutor',
            'tutor_id' => $tutor?->id,
            'staff_number' => $tutor?->staff_number,
            'faculty_id' => $tutor?->faculty_id,
            'faculty_code' => $tutor?->faculty?->code,
            'faculty_name' => $tutor?->faculty?->name,
        ];
    }
}
