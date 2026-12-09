<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Resources;

use App\Services\Attendance\AttendanceSampleDataService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceWindowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id, 'class_session_id' => (int) $this->class_session_id,
            'is_demonstration' => $this->records()->where('academic_snapshot->demo->generator', AttendanceSampleDataService::GENERATOR)->exists(),
            'state' => $this->state->value, 'schedule_timezone' => $this->schedule_timezone,
            'schedule_semantics' => $this->schedule_semantics,
            'scheduled_starts_at' => $this->scheduled_starts_at->utc()->toIso8601String(),
            'scheduled_ends_at' => $this->scheduled_ends_at->utc()->toIso8601String(),
            'first_opened_at' => $this->first_opened_at?->utc()->toIso8601String(),
            'late_deadline_at' => $this->late_deadline_at?->utc()->toIso8601String(),
            'correction_deadline_at' => $this->correction_deadline_at->utc()->toIso8601String(),
            'closed_at' => $this->closed_at?->utc()->toIso8601String(),
            'roster_frozen_at' => $this->roster_frozen_at?->utc()->toIso8601String(),
            'finalized_at' => $this->finalized_at?->utc()->toIso8601String(),
            'suspended_at' => $this->suspended_at?->utc()->toIso8601String(),
        ];

        if (in_array($request->user()?->getRawOriginal('role'), ['tutor', 'admin'], true)) {
            $data['class_latitude'] = $this->class_latitude !== null ? (float) $this->class_latitude : null;
            $data['class_longitude'] = $this->class_longitude !== null ? (float) $this->class_longitude : null;
            $data['geofence_radius_meters'] = $this->geofence_radius_meters !== null ? (int) $this->geofence_radius_meters : null;
        }

        return $data;
    }
}
