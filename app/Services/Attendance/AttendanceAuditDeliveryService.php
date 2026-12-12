<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\AttendanceRecordChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

class AttendanceAuditDeliveryService
{
    public function __construct(private readonly AttendanceAuditHttpClient $http) {}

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
        if (config('audit_user.auto_audit.enabled', true)) {
            return 'coordination_required';
        }
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Audit delivery must run after attendance commits.');
        }
        $claimed = DB::transaction(function () use ($event) {
            $current = AttendanceRecordChange::whereKey($event->id)->lockForUpdate()->first();
            if ($current === null || $current->attempts >= 3 || $current->audit_delivery_status === 'delivered' || $current->actor === null
                || ($current->next_attempt_at !== null && $current->next_attempt_at->isFuture())) {
                return null;
            }
            // Lease and a three-attempt ceiling bound retries; the event identifier remains stable.
            $current->forceFill(['attempts' => $current->attempts + 1,
                'next_attempt_at' => CarbonImmutable::now('UTC')->addMinutes(5)])->save();

            return $current;
        });
        if ($claimed === null) {
            return 'deferred';
        }
        try {
            $ack = $this->http->send($claimed);
            if (($ack['result'] ?? null) !== 'accepted') {
                throw new \RuntimeException('Audit acknowledgement unresolved.');
            }
            $claimed->forceFill(['audit_delivery_status' => 'delivered', 'audit_log_id' => $ack['audit_log_id'],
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
