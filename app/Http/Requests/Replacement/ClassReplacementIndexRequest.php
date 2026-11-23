<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Validates query parameters for listing and filtering tutor class-replacement requests.
 */

namespace App\Http\Requests\Replacement;

use App\Models\ClassReplacementRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClassReplacementIndexRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in(ClassReplacementRequest::allowedStatuses())],
            'tutor_id' => ['nullable', 'integer', 'exists:tutors,id'],
            'teacher_id' => ['nullable', 'integer', 'exists:tutors,id'],
            'course_offering_id' => ['nullable', 'integer', 'exists:course_offerings,id'],
            'proposed_venue_id' => ['nullable', 'integer', 'exists:venues,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
