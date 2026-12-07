<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class AttendanceHistory
{
    public function snapshot(AttendanceRecord $record): array
    {
        return [
            'outcome' => $record->outcome?->value, 'verification_status' => $record->verification_status->value,
            'recording_method' => $record->recording_method, 'checked_in_at' => $record->checked_in_at?->toIso8601String(),
            'recorded_at' => $record->recorded_at?->toIso8601String(), 'recorded_by_user_id' => $record->recorded_by_user_id,
            'verified_at' => $record->verified_at?->toIso8601String(), 'verified_by_user_id' => $record->verified_by_user_id,
            'leave_request_id' => $record->leave_request_id, 'version' => $record->version,
        ];
    }

    /** Called only inside the transaction that changes attendance. No external delivery here. */
    public function record(AttendanceWindow $window, ?AttendanceRecord $record, ?User $actor, string $type,
        ?array $before, array $after, ?string $reason = null, ?string $operation = null): AttendanceRecordChange
    {
        $event = new AttendanceRecordChange;
        $event->forceFill([
            'event_id' => (string) Str::uuid(), 'operation_id' => $operation ?? (string) Str::uuid(),
            'attendance_window_id' => $window->id, 'attendance_record_id' => $record?->id,
            'actor_user_id' => $actor?->id, 'actor_type' => $actor ? 'human' : 'system',
            'event_type' => $type, 'before_values' => $before, 'after_values' => $after,
            'reason' => $reason, 'leave_request_id' => $record?->leave_request_id,
            'occurred_at' => CarbonImmutable::now('UTC'), 'audit_delivery_status' => 'pending',
        ])->save();

        return $event;
    }
}
