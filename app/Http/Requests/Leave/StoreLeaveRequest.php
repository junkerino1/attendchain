<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Validates student leave application submission payloads.
 */

namespace App\Http\Requests\Leave;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeaveRequest extends FormRequest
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
            'course_offering_id' => ['nullable', 'integer', 'exists:course_offerings,id'],
            'class_session_id' => ['nullable', 'integer', 'exists:class_sessions,id'],
            'leave_type' => ['required', 'string', Rule::in(LeaveRequest::allowedLeaveTypes())],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'attachment_name' => ['nullable', 'string', 'max:255'],
            // A stored path is assigned by the server after a real upload.
            'attachment_reference' => ['prohibited'],
            'attachment' => [
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png,webp,gif,doc,docx',
                'mimetypes:application/pdf,image/jpeg,image/png,image/webp,image/gif,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'max:10240',
            ],
        ];
    }
}
