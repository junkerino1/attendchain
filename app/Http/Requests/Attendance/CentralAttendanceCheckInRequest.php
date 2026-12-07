<?php

/** Author: LIM SHEREEN (2509846) | No client-controlled identity or session in central check-in. */

namespace App\Http\Requests\Attendance;

use App\Exceptions\AttendanceCheckInFailure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CentralAttendanceCheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->getRawOriginal('role') === 'student';
    }

    public function rules(): array
    {
        return ['method' => ['required', Rule::in(['qr', 'pin'])], 'credential' => ['required', 'string', 'max:512'],
            'student_id' => 'prohibited', 'user_id' => 'prohibited', 'class_session_id' => 'prohibited', 'attendance_window_id' => 'prohibited',
            'session_id' => 'prohibited', 'course_offering_id' => 'prohibited', 'course_id' => 'prohibited', 'actor_user_id' => 'prohibited', 'role' => 'prohibited', 'outcome' => 'prohibited', 'checked_in_at' => 'prohibited'];
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->input('method') === 'pin' && $validator->errors()->keys() === ['credential']) {
            throw new AttendanceCheckInFailure('INVALID_PIN_FORMAT');
        }
        parent::failedValidation($validator);
    }
}
