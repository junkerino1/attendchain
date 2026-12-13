<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'academic_term_id' => ['required_with:academic_week', 'integer', 'min:1'],
            'academic_week' => ['sometimes', 'integer', 'between:1,60'],
            'course_id' => ['sometimes', 'integer', 'min:1'], 'class_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:100'],
            'academic_status' => ['sometimes', Rule::in(['scheduled', 'completed', 'cancelled', 'replacement'])],
            'verification_status' => ['sometimes', Rule::in(['pending', 'verified', 'not_recorded'])],
            'window_state' => ['sometimes', Rule::in(['not_recorded', 'open', 'closed', 'suspended'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'course_offering_id' => ['sometimes', 'integer', 'min:1'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', ...($this->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'actor_user_id' => ['prohibited'],
            'student_id' => [Rule::prohibitedIf($this->user()?->getRawOriginal('role') !== 'admin'), 'sometimes', 'integer', 'min:1'],
            'tutor_id' => [Rule::prohibitedIf($this->user()?->getRawOriginal('role') !== 'admin'), 'sometimes', 'integer', 'min:1'],
            'faculty_id' => ['prohibited'],
        ];
    }
}
