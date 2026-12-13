<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Requests\Attendance;

use App\Exceptions\AttendanceCheckInFailure;
use App\Services\Attendance\AttendanceDeviceGuard;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->route()?->getActionMethod() === 'checkIn') {
            app(AttendanceDeviceGuard::class)->assertPhone($this);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('reason') && is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    public function rules(): array
    {
        $action = $this->route()->getActionMethod();
        $rules = [
            'actor_user_id' => 'prohibited', 'role' => 'prohibited', 'checked_in_at' => 'prohibited',
            'verified_by_user_id' => 'prohibited', 'verification_status' => 'prohibited', 'user_id' => 'prohibited',
        ];
        if ($action === 'checkIn') {
            return $rules + [
                'student_id' => 'prohibited',
                'outcome' => 'prohibited',
                'check_in_ip' => 'prohibited',
                'is_flagged' => 'prohibited',
                'flag_reasons' => 'prohibited',
                'flag_details' => 'prohibited',
                'distance_from_class_meters' => 'prohibited',
                'method' => ['required', Rule::in(['qr'])],
                'credential' => ['required', 'string', 'max:2048'],
                'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
                'location_accuracy_meters' => ['nullable', 'numeric', 'between:0,100000'],
            ];
        }
        if (in_array($action, ['manual', 'correct', 'cancel', 'close', 'finalize', 'review'], true)) {
            $rules['reason'] = ['required', 'string', 'min:10', 'max:1000', 'regex:/\pL/u'];
        }
        if (in_array($action, ['manual', 'correct'], true)) {
            $rules['outcome'] = ['required', Rule::in(['present', 'late', 'absent', 'excused'])];
        }
        if ($action === 'manual') {
            $rules['student_id'] = ['required', 'integer', 'min:1'];
        } else {
            $rules['student_id'] = 'prohibited';
        }
        if (in_array($action, ['correct', 'cancel'], true)) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }
        if ($action === 'cancel') {
            $rules['outcome'] = 'prohibited';
            $rules['mark_absent'] = ['nullable', 'boolean'];
        }
        if ($action === 'verifySession') {
            $rules['records'] = ['sometimes', 'array', 'min:1', 'max:1000'];
            $rules['records.*'] = ['required', 'array:id,version'];
            $rules['records.*.id'] = ['required', 'integer', 'min:1', 'distinct'];
            $rules['records.*.version'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator): void
    {
        if (
            $this->route()?->getActionMethod() === 'checkIn'
            && $this->input('method') === 'pin'
            && array_diff($validator->errors()->keys(), ['method', 'credential']) === []
        ) {
            throw new AttendanceCheckInFailure('QR_JWT_REQUIRED');
        }
        parent::failedValidation($validator);
    }
}
