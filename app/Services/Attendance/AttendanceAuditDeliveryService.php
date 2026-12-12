<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecordChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

class AttendanceAuditDeliveryService
{
    public function __construct(private readonly AttendanceAuditHttpClient $http) {}

    public function afterCommit(AttendanceRecordChange $event): void
    {
        if (! config('attendance.audit_delivery_enabled', true)) {
            return;
        }
        $connection = $event->getConnectionName();
        $id = $event->id;
        $uuid = $event->event_id;
        $event->getConnection()->afterCommit(function () use ($connection, $id, $uuid): void {
            try {
                $event = AttendanceRecordChange::on($connection)->whereKey($id)->where('event_id', $uuid)->first();
                if ($event !== null) {
                    $this->deliver($event);
                }
            } catch (Throwable) {
                // A crash/missing migration leaves the committed pending row recoverable.
                Log::warning('M2 audit delivery deferred; committed outbox will be retried.', ['event_id' => $uuid]);
            }
        });
    }

    public function deliver(AttendanceRecordChange $event): string
    {
        if (! config('attendance.audit_delivery_enabled', true)) {
            return 'disabled';
        }
        if ($this->http->isSynthetic($event)) {
            return 'synthetic_disabled';
        }
        if ($event->getConnection()->transactionLevel() !== 0) {
            throw new LogicException('Audit delivery must run after attendance commits.');
        }
        $token = (string) Str::uuid();
        $claimed = $event->getConnection()->transaction(function () use ($event, $token) {
            $row = AttendanceRecordChange::on($event->getConnectionName())->whereKey($event->id)
                ->where('event_id', $event->event_id)->lockForUpdate()->first();
            if ($row === null || $row->audit_verification_status === 'verified' || $row->next_attempt_at?->isFuture()) {
                return null;
            }
            // Bounded HTTP calls finish before this lease; the token fences stale workers.
            $row->forceFill(['attempts' => $row->attempts + 1, 'audit_lease_token' => $token,
                'audit_last_attempt_at' => CarbonImmutable::now('UTC'),
                'next_attempt_at' => CarbonImmutable::now('UTC')->addMinutes(5)])->save();

            return $row;
        });
        if ($claimed === null) {
            return 'deferred';
        }
        try {
            $ack = $this->http->send($claimed);
            if (($ack['result'] ?? null) !== 'accepted') {
                throw new LogicException('Submission unavailable or acknowledgement invalid.');
            }
            // Persist acceptance BEFORE verification so retries resume the same M6 log.
            if (! $this->updateClaim($claimed, $token, [
                'audit_delivery_status' => 'delivered', 'audit_log_id' => $ack['audit_log_id'],
                'audit_tx_hash' => $ack['transaction_reference'], 'audit_payload_hash' => $ack['payload_hash'],
                'audit_submitted_at' => $claimed->audit_submitted_at ?? CarbonImmutable::now('UTC'),
                'audit_response_at' => CarbonImmutable::parse($ack['response_timestamp']), 'delivery_error' => null,
            ])) {
                return 'deferred';
            }
            $claimed->refresh();
            $proof = $this->http->verify($claimed);
            if (($proof['result'] ?? null) !== 'verified') {
                throw new LogicException('Receipt verification unavailable or invalid.');
            }
            $saved = $this->updateClaim($claimed, $token, [
                'audit_verification_status' => 'verified', 'audit_verification_id' => $proof['receipt']['id'],
                'audit_tx_hash' => $proof['transaction_reference'], 'audit_receipt' => json_encode($proof['receipt'], JSON_THROW_ON_ERROR),
                'audit_verified_at' => CarbonImmutable::parse($proof['receipt']['verified_at']),
                'audit_response_at' => CarbonImmutable::parse($proof['response_timestamp']),
                'audit_lease_token' => null, 'next_attempt_at' => null, 'delivery_error' => null,
            ]);

            return $saved ? 'verified' : 'deferred';
        } catch (Throwable) {
            $claimed->refresh();
            $this->updateClaim($claimed, $token, [
                'audit_delivery_status' => $claimed->audit_log_id === null ? 'failed' : 'delivered',
                'audit_verification_status' => $claimed->audit_log_id === null ? 'pending' : 'failed',
                'delivery_error' => $claimed->audit_log_id === null
                    ? 'M6 submission unavailable or acknowledgement invalid; retry scheduled.'
                    : 'M6 receipt verification incomplete or invalid; retry scheduled.',
                'audit_lease_token' => null,
                // No terminal attempt ceiling: recovery must not strand legitimate events.
                'next_attempt_at' => CarbonImmutable::now('UTC')->addSeconds(min(3600, 30 * (2 ** min(7, $claimed->attempts - 1)))),
            ]);

            return 'failed';
        }
    }

    private function updateClaim(AttendanceRecordChange $event, string $token, array $values): bool
    {
        return AttendanceRecordChange::on($event->getConnectionName())->whereKey($event->id)
            ->where('event_id', $event->event_id)->where('audit_lease_token', $token)->update($values) === 1;
    }
}
