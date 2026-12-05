<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method product for validating and attaching Student account profiles.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning\Products;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Enums\UserRole;
use App\Models\Cohort;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class StudentAccountProduct implements RoleAccountProductInterface
{
    public function role(): UserRole
    {
        return UserRole::Student;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function validatePayload(array $payload): void
    {
        $errors = [];

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid institutional student email address is required.';
        } else {
            $domain = substr((string) strrchr($email, '@'), 1);
            $isInstitutional = (bool) preg_match(
                '/^(student\.tarc\.edu\.my|tarc\.edu\.my|[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:edu\.my|edu))$/i',
                $domain
            );

            if (! $isInstitutional) {
                $errors['email'][] = 'Student accounts require an @student.tarc.edu.my or valid institutional academic email address.';
            }
        }

        $studentNumber = strtoupper(trim((string) ($payload['student_number'] ?? '')));
        if ($studentNumber === '') {
            $errors['student_number'][] = 'The student_number field is required when provisioning a student account.';
        } elseif (strlen($studentNumber) > 30 || ! preg_match('/^[A-Z0-9\-_]+$/', $studentNumber)) {
            $errors['student_number'][] = 'The student_number must be 1-30 uppercase alphanumeric, hyphen, or underscore characters.';
        } elseif (Student::query()->where('student_number', $studentNumber)->exists()) {
            $errors['student_number'][] = 'The student_number has already been registered.';
        }

        $cohortId = filter_var($payload['cohort_id'] ?? null, FILTER_VALIDATE_INT);
        if ($cohortId === false || $cohortId <= 0) {
            $errors['cohort_id'][] = 'A valid cohort_id is required when provisioning a student account.';
        } elseif (! Cohort::query()->whereKey($cohortId)->exists()) {
            $errors['cohort_id'][] = 'The selected cohort_id does not exist.';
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
        $student = Student::query()->create([
            'user_id' => $user->id,
            'cohort_id' => (int) $payload['cohort_id'],
            'student_number' => strtoupper(trim((string) $payload['student_number'])),
        ]);

        $student->load(['cohort.programme.faculty']);

        return $student;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $user->loadMissing(['student.cohort.programme.faculty']);
        $student = $user->student;

        return [
            'profile_type' => 'student',
            'student_id' => $student?->id,
            'student_number' => $student?->student_number,
            'cohort_id' => $student?->cohort_id,
            'intake_code' => $student?->cohort?->intake_code,
            'programme_code' => $student?->cohort?->programme?->code,
            'faculty_code' => $student?->cohort?->programme?->faculty?->code,
        ];
    }
}
