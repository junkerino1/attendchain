<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (array_key_exists('flagged', $this->all()) || array_key_exists('flagged', $this->query())) {
            $isInternal = $this->attributes->get('attendchain_internal_service') === true;
            $role = $this->user()?->getRawOriginal('role');
            if (! $isInternal && ! in_array($role, ['tutor', 'admin'], true)) {
                return false;
            }
        }

        return ! $this->filled('tutor_id')
            || $this->attributes->get('attendchain_internal_service') === true
            || $this->user()?->getRawOriginal('role') === 'admin';
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('flagged') && is_string($this->input('flagged'))) {
            $normalized = strtolower(trim($this->input('flagged')));
            if ($normalized === 'true') {
                $this->merge(['flagged' => true]);
            } elseif ($normalized === 'false') {
                $this->merge(['flagged' => false]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'academic_term_id' => ['nullable', 'integer', 'min:1'], 'course_offering_id' => ['nullable', 'integer', 'min:1'],
            'course_id' => ['nullable', 'integer', 'min:1'], 'faculty_id' => ['nullable', 'integer', 'min:1'],
            'class_id' => ['nullable', 'integer', 'min:1'],
            'tutor_id' => ['nullable', 'integer', 'min:1'],
            'official_only' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['date', 'student', 'outcome', 'verification_status'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'student_id' => ['nullable', 'integer', 'min:1'], 'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'outcome' => ['nullable', Rule::in(['present', 'late', 'absent', 'excused', 'unresolved'])],
            'verification_status' => ['nullable', Rule::in(['pending', 'verified'])],
            'flagged' => ['nullable', 'boolean'],
            'checked_in' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'between:1,100'],
            'limit' => ['nullable', 'integer', 'between:1,500'], 'threshold' => ['nullable', 'numeric', 'between:0,100'],
            'actor_user_id' => 'prohibited', 'role' => 'prohibited',
        ];
    }
}
