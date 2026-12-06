<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Secure Coding (Input Validation)
 * Description: Validates updates to configurable low-attendance and cooldown alert policies.
 */

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAlertPolicyRequest extends FormRequest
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
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'min_attendance_percentage' => ['required', 'numeric', 'min:1', 'max:100'],
            'late_warning_threshold' => ['required', 'integer', 'min:1', 'max:50'],
            'alert_cooldown_days' => ['required', 'integer', 'min:0', 'max:90'],
            'is_active' => ['sometimes', 'boolean'],
            'request_id' => ['nullable', 'string', 'max:64'],
            'timestamp' => ['nullable', 'date'],
        ];
    }
}
