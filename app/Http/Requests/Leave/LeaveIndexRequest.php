<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Validates query parameters for listing and filtering student leave requests.
 */

namespace App\Http\Requests\Leave;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveIndexRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in(LeaveRequest::allowedStatuses())],
            'leave_type' => ['nullable', 'string', Rule::in(LeaveRequest::allowedLeaveTypes())],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'course_offering_id' => ['nullable', 'integer', 'exists:course_offerings,id'],
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
