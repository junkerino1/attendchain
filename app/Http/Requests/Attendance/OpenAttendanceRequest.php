<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Requests\Attendance;

use App\Models\AttendanceWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class OpenAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && Gate::forUser($this->user())
            ->allows('open', [AttendanceWindow::class, $this->route('session')]);
    }

    public function rules(): array
    {
        return [
            'actor_user_id' => ['prohibited'],
            'student_id' => ['prohibited'],
            'opened_at' => ['prohibited'],
            'late_deadline_at' => ['prohibited'],
            'pin' => ['prohibited'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'geofence_radius_meters' => ['nullable', 'integer', 'between:1,5000'],
        ];
    }
}
