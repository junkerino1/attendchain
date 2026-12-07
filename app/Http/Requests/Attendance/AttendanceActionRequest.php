<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceActionRequest extends FormRequest
{
    public function authorize(): bool
    {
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
            return $rules + ['student_id' => 'prohibited', 'outcome' => 'prohibited',
                'method' => ['required', Rule::in(['qr', 'pin'])], 'credential' => ['required', 'string', 'max:512']];
        }
        if (in_array($action, ['manual', 'correct', 'close', 'finalize', 'review'], true)) {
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
        if ($action === 'correct') {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }
}
