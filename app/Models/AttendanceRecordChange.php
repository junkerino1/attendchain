<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Models;

use App\Services\Attendance\AttendanceAuditDeliveryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AttendanceRecordChange extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['before_values' => 'array', 'after_values' => 'array',
            'occurred_at' => 'immutable_datetime', 'next_attempt_at' => 'immutable_datetime', 'attempts' => 'integer',
            'audit_receipt' => 'array', 'audit_submitted_at' => 'immutable_datetime',
            'audit_verified_at' => 'immutable_datetime', 'audit_response_at' => 'immutable_datetime',
            'audit_last_attempt_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::created(fn (self $change) => app(AttendanceAuditDeliveryService::class)->afterCommit($change));
        static::updating(function (self $change): void {
            $deliveryFields = ['audit_delivery_status', 'audit_log_id', 'attempts', 'next_attempt_at', 'delivery_error', 'updated_at',
                'audit_verification_status', 'audit_tx_hash', 'audit_payload_hash', 'audit_verification_id', 'audit_receipt',
                'audit_submitted_at', 'audit_verified_at', 'audit_response_at', 'audit_last_attempt_at', 'audit_lease_token'];
            if (array_diff(array_keys($change->getDirty()), $deliveryFields) !== []) {
                throw new LogicException('Attendance event content is immutable.');
            }
        });
        static::deleting(fn () => throw new LogicException('Attendance history cannot be deleted.'));
    }

    public function window(): BelongsTo
    {
        return $this->belongsTo(AttendanceWindow::class, 'attendance_window_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function scopePendingDelivery(Builder $query): Builder
    {
        return $query->where('audit_verification_status', '!=', 'verified');
    }

    /** Derived presentation; not another independently persisted status system. */
    public function getBlockchainStatusAttribute(): string
    {
        if ($this->audit_verification_status === 'verified') {
            return 'verified';
        }
        if ($this->delivery_error !== null) {
            return $this->next_attempt_at?->isFuture() ? 'retry_pending' : 'failed';
        }

        return $this->audit_log_id !== null ? 'submitted' : 'pending';
    }

    public function auditSummary(): array
    {
        return ['status' => $this->blockchain_status, 'audit_log_id' => $this->audit_log_id,
            'transaction_reference' => $this->audit_tx_hash,
            'verification_status' => $this->audit_verification_status ?? 'pending',
            'verification_id' => $this->audit_verification_id,
            'submitted_at' => $this->audit_submitted_at?->toIso8601String(),
            'verified_at' => $this->audit_verified_at?->toIso8601String(),
            'response_at' => $this->audit_response_at?->toIso8601String(),
            'attempts' => $this->attempts, 'next_attempt_at' => $this->next_attempt_at?->toIso8601String(),
            'error' => $this->delivery_error];
    }
}
