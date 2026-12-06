<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 - Secure Coding (Input Validation)
 * Description: Validates manual or batch low-attendance notification trigger payloads.
 */

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;

class TriggerLowAttendanceAlertRequest extends FormRequest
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
            'course_offering_id' => ['nullable', 'integer', 'exists:course_offerings,id'],
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'force' => ['sometimes', 'boolean'],
            'request_id' => ['nullable', 'string', 'max:64'],
            'timestamp' => ['nullable', 'date'],
        ];
    }
}
