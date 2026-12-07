<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates admin requests to provision a new role-based AttendChain user account.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('email'))) {
            $updates['email'] = strtolower(trim($this->input('email')));
        }

        if (is_string($this->input('role'))) {
            $updates['role'] = strtolower(trim($this->input('role')));
        }

        if (is_string($this->input('status'))) {
            $updates['status'] = strtolower(trim($this->input('status')));
        }

        if (is_string($this->input('student_number'))) {
            $updates['student_number'] = strtoupper(trim($this->input('student_number')));
        }

        if (is_string($this->input('staff_number'))) {
            $updates['staff_number'] = strtoupper(trim($this->input('staff_number')));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $role = strtolower(trim((string) $this->input('role', '')));

        $staffNumberRules = [
            'required_if:role,tutor,admin,faculty_admin',
            'nullable',
            'string',
            'max:30',
            'regex:/^[A-Z0-9\-_]+$/',
        ];

        if ($role === 'tutor') {
            $staffNumberRules[] = Rule::unique('tutors', 'staff_number');
        } elseif (in_array($role, ['admin', 'faculty_admin'], true)) {
            $staffNumberRules[] = Rule::unique('admins', 'staff_number');
        }

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string', Rule::in(['admin', 'faculty_admin', 'student', 'tutor', 'parent'])],
            'status' => ['nullable', 'string', Rule::in(['pending', 'active', 'suspended'])],
            'password' => ['nullable', 'string', 'min:8', 'max:128'],
            'profile_picture_url' => ['nullable', 'url:http,https', 'max:2048'],
            'profile_picture' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,gif',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
                'max:10240',
            ],
            'student_number' => [
                'required_if:role,student',
                'nullable',
                'string',
                'max:30',
                'regex:/^[A-Z0-9\-_]+$/',
                'unique:students,student_number',
            ],
            'cohort_id' => ['required_if:role,student', 'nullable', 'integer', 'min:1'],
            'staff_number' => $staffNumberRules,
            'faculty_id' => ['required_if:role,tutor', 'nullable', 'integer', 'min:1'],
            'student_ids' => ['nullable', 'array', 'max:20'],
            'student_ids.*' => ['integer', 'min:1', 'distinct', 'exists:students,id'],
        ];
    }
}
