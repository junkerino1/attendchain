<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Secure Coding (Input Validation)
 * Description: Validates inter-module and admin requests to dispatch AttendChain notifications.
 */

namespace App\Http\Requests\Notifications;

use App\Models\NotificationRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DispatchNotificationRequest extends FormRequest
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
            'recipient_user_id' => ['required', 'integer', 'exists:users,id'],
            'event_type' => ['required', 'string', Rule::in(NotificationRecord::EVENT_TYPES)],
            'channel' => ['nullable', 'string', Rule::in(NotificationRecord::CHANNELS)],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'course_offering_id' => ['nullable', 'integer', 'exists:course_offerings,id'],
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'leave_request_id' => ['nullable', 'integer', 'min:1'],
            'class_replacement_request_id' => ['nullable', 'integer', 'min:1'],
            'metadata' => ['nullable', 'array'],
            'request_id' => ['nullable', 'string', 'max:64'],
            'timestamp' => ['nullable', 'date'],
        ];
    }
}
