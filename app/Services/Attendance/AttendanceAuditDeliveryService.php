<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\AttendanceRecordChange;
use App\Patterns\Facade\AuditManagementFacade;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

class AttendanceAuditDeliveryService
{
    /** Default disabled pending M6 contract confirmation. Never invoke from an attendance transaction. */
    public function deliver(AttendanceRecordChange $event): string
    {
        // Demonstration history is permanently excluded, even if real-event delivery is enabled later.
        if (str_starts_with($event->event_type, 'attendance.demo.')
            || $event->window?->records()->where('academic_snapshot->demo->generator', AttendanceSampleDataService::GENERATOR)->exists()) {
            return 'synthetic_disabled';
        }
        if (! config('attendance.audit_delivery_enabled', false)) {
            return 'disabled';
        }
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Audit delivery must run after attendance commits.');
        }
        $claimed = DB::transaction(function () use ($event) {
            $current = AttendanceRecordChange::whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($current->audit_delivery_status === 'delivered' || $current->actor === null
                || ($current->next_attempt_at !== null && $current->next_attempt_at->isFuture())) {
                return null;
            }
            // Lease prevents concurrent delivery. Retry remains manual while M6 has no idempotent request contract.
            $current->forceFill(['attempts' => $current->attempts + 1,
                'next_attempt_at' => CarbonImmutable::now('UTC')->addMinutes(5)])->save();

            return $current;
        });
        if ($claimed === null) {
            return 'deferred';
        }
        try {
            $log = app(AuditManagementFacade::class)->recordAuditEvent(
                actor: $claimed->actor, module: 'module2', eventType: $claimed->event_type,
                action: 'Attendance history event recorded.',
                payload: ['event_id' => $claimed->event_id, 'operation_id' => $claimed->operation_id],
                requestId: $claimed->event_id,
                anchorOnBlockchain: false, generateAiSummary: false);
            $claimed->forceFill(['audit_delivery_status' => 'delivered', 'audit_log_id' => $log->id,
                'delivery_error' => null, 'next_attempt_at' => null])->save();

            return 'delivered';
        } catch (Throwable) {
            // No provider exception bodies, tokens, personal data or credential values enter stored errors.
            $claimed->forceFill(['audit_delivery_status' => 'failed',
                'delivery_error' => 'M6 delivery failed; inspect M6 safely before authorising retry.',
                'next_attempt_at' => CarbonImmutable::now('UTC')->addMinutes(5)])->save();

            return 'failed';
        }
    }
}
