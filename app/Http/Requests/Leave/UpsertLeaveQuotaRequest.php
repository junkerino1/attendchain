<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Validates Faculty Admin upsert of default or student-specific LeaveQuota policies.
 */

namespace App\Http\Requests\Leave;

use Illuminate\Foundation\Http\FormRequest;

class UpsertLeaveQuotaRequest extends FormRequest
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
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'annual_limit' => ['required', 'integer', 'min:1', 'max:60'],
            'medical_limit' => ['required', 'integer', 'min:1', 'max:90'],
            'emergency_limit' => ['required', 'integer', 'min:1', 'max:30'],
            'carry_forward_days' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
