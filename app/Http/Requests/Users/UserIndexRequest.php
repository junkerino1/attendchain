<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates query filters and pagination parameters for listing AttendChain user accounts.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'string', Rule::in(['admin', 'faculty_admin', 'student', 'tutor', 'parent'])],
            'status' => ['nullable', 'string', Rule::in(['pending', 'active', 'suspended'])],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
