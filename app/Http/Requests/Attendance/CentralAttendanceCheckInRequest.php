<?php

/** Author: LIM SHEREEN (2509846) | No client-controlled identity or session in central check-in. */

namespace App\Http\Requests\Attendance;

use App\Exceptions\AttendanceCheckInFailure;
use App\Services\Attendance\AttendanceDeviceGuard;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CentralAttendanceCheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user()?->getRawOriginal('role') !== 'student') {
            return false;
        }

        app(AttendanceDeviceGuard::class)->assertPhone($this);

        return true;
    }

    public function rules(): array
    {
        return [
            'method' => ['required', Rule::in(['qr'])],
            'credential' => ['required', 'string', 'max:2048'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'location_accuracy_meters' => ['nullable', 'numeric', 'between:0,100000'],
            'student_id' => 'prohibited',
            'user_id' => 'prohibited',
            'class_session_id' => 'prohibited',
            'attendance_window_id' => 'prohibited',
            'session_id' => 'prohibited',
            'course_offering_id' => 'prohibited',
            'course_id' => 'prohibited',
            'actor_user_id' => 'prohibited',
            'role' => 'prohibited',
            'outcome' => 'prohibited',
            'checked_in_at' => 'prohibited',
            'check_in_ip' => 'prohibited',
            'is_flagged' => 'prohibited',
            'flag_reasons' => 'prohibited',
            'flag_details' => 'prohibited',
            'distance_from_class_meters' => 'prohibited',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->input('method') === 'pin' && array_diff($validator->errors()->keys(), ['method', 'credential']) === []) {
            throw new AttendanceCheckInFailure('QR_JWT_REQUIRED');
        }
        parent::failedValidation($validator);
    }
}
