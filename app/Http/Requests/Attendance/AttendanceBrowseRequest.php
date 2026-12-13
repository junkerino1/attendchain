<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Validation\Rule;

class AttendanceBrowseRequest extends AttendanceIndexRequest
{
    public function authorize(): bool
    {
        return $this->user()?->getRawOriginal('role') === 'admin';
    }

    public function rules(): array
    {
        return parent::rules() + ['kind' => ['required', Rule::in(['students', 'courses', 'classes', 'tutors'])]];
    }
}
