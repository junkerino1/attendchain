<?php

/** Author: LIM SHEREEN (2509846) | Additive M3 read-only contract for M2. */

namespace App\Http\Requests\Leave;

use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\LeaveQuota;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ApprovedStudentLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('attendchain_internal_service') === true
            || ($this->user() !== null && Gate::allows('viewStudentQuota', [LeaveQuota::class, $this->route('student')]));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['request_id' => $this->header('X-Request-Id'), 'timestamp' => $this->header('X-Timestamp')]);
    }

    public function rules(): array
    {
        return [
            'request_id' => ['required', 'uuid'],
            'timestamp' => ['required', 'date_format:Y-m-d\TH:i:s\Z'],
            'academic_term_id' => ['required', 'integer', 'exists:academic_terms,id'],
            'course_offering_id' => ['sometimes', 'integer', 'exists:course_offerings,id'],
            'class_session_id' => ['sometimes', 'integer', 'exists:class_sessions,id'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'after_id' => ['sometimes', 'integer', 'min:0'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $time = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $this->input('timestamp'), 'UTC');
            if (abs($time->getTimestamp() - CarbonImmutable::now('UTC')->getTimestamp()) > 300) {
                $validator->errors()->add('timestamp', 'Please send a current UTC request timestamp.');
            }
            if ($this->filled('date_from') && $this->filled('date_to') && $this->input('date_to') < $this->input('date_from')) {
                $validator->errors()->add('date_to', 'The end date must be on or after the start date.');
            }
            if ($this->has('course_offering_id') && ! CourseOffering::whereKey($this->integer('course_offering_id'))
                ->where('academic_term_id', $this->integer('academic_term_id'))->exists()) {
                $validator->errors()->add('course_offering_id', 'The course does not belong to the requested academic term.');
            }
            if ($this->has('class_session_id')) {
                $session = ClassSession::with('timetableSlot.class.courseOffering')->find($this->integer('class_session_id'));
                $offering = $session?->timetableSlot?->class?->courseOffering;
                if ($offering === null || $offering->academic_term_id !== $this->integer('academic_term_id')
                    || ($this->has('course_offering_id') && $offering->id !== $this->integer('course_offering_id'))) {
                    $validator->errors()->add('class_session_id', 'The class does not belong to the requested academic scope.');
                }
            }
        }];
    }
}
