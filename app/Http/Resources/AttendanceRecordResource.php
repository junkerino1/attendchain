<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Resources;

use App\Services\Attendance\AttendanceSampleDataService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'student_id' => (int) $this->student_id,
            'student_number' => $this->whenLoaded('student', fn () => $this->student->student_number),
            'student_name' => $this->whenLoaded('student', fn () => $this->student->name),
            'class_session_id' => (int) $this->class_session_id,
            'outcome' => $this->outcome?->value, 'verification_status' => $this->verification_status->value,
            'recording_method' => $this->recording_method,
            'checked_in_at' => $this->checked_in_at?->utc()->toIso8601String(),
            'recorded_at' => $this->recorded_at?->utc()->toIso8601String(),
            'verified_at' => $this->verified_at?->utc()->toIso8601String(),
            'version' => (int) $this->version,
            'demonstration' => AttendanceSampleDataService::provenance($this->academic_snapshot),
        ];
    }
}
