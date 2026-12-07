<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Models;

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
            'occurred_at' => 'immutable_datetime', 'next_attempt_at' => 'immutable_datetime', 'attempts' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $change): void {
            $deliveryFields = ['audit_delivery_status', 'audit_log_id', 'attempts', 'next_attempt_at', 'delivery_error', 'updated_at'];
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
        return $query->where('audit_delivery_status', 'pending');
    }
}
