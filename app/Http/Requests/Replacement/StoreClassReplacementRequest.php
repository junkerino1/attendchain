<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Validates tutor class-replacement request submissions including proposed date,
 *              time window (HH:MM or HH:MM:SS), venue, and reason.
 */

namespace App\Http\Requests\Replacement;

use Illuminate\Foundation\Http\FormRequest;

class StoreClassReplacementRequest extends FormRequest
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
            'class_session_id' => ['required', 'integer', 'exists:class_sessions,id'],
            'tutor_id' => ['nullable', 'integer', 'exists:tutors,id'],
            'teacher_id' => ['nullable', 'integer', 'exists:tutors,id'],
            'proposed_venue_id' => ['nullable', 'integer', 'exists:venues,id'],
            'proposed_date' => ['required', 'date'],
            'proposed_start_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'proposed_end_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'strict_conflict_check' => ['sometimes', 'boolean'],
        ];
    }
}
