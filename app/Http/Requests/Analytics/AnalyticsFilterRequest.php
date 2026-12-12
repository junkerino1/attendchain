<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Secure Coding (Input Validation & Whitelisting)
 * Description: Validates and normalizes academic analytics filter parameters.
 */

namespace App\Http\Requests\Analytics;

use App\DTOs\AnalyticsFilter;
use App\Models\Tutor;
use Illuminate\Foundation\Http\FormRequest;

class AnalyticsFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->filled('tutor_id')
            || $this->attributes->get('attendchain_internal_service') === true
            || ($this->user()?->getRawOriginal('role') === 'admin' && $this->user()->admin?->faculty_id !== null);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'strategy' => ['nullable', 'string', 'in:turn_up,low_attendance,leave_trends,all'],
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'reporting_faculty_id' => $this->attributes->get('attendchain_internal_service') === true
                ? ['nullable', 'integer', 'min:1'] : ['prohibited'],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'tutor_id' => ['nullable', 'integer', 'min:1'],
            'course_offering_id' => ['nullable', 'integer', 'exists:course_offerings,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'threshold' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
            'request_id' => ['nullable', 'string', 'max:64'],
            'timestamp' => ['nullable', 'date'],
        ];
    }

    public function toFilterDto(): AnalyticsFilter
    {
        $filter = AnalyticsFilter::fromArray($this->validated());
        if ($filter->tutorId !== null && $this->attributes->get('attendchain_internal_service') !== true) {
            abort_unless(Tutor::query()->teachingInFaculty($this->user()->admin->faculty_id)->whereKey($filter->tutorId)->exists(),
                403, 'Tutor is outside your reporting scope.');
        }

        return $filter;
    }
}
