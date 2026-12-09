<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Models;

use App\Enums\AttendanceWindowState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class AttendanceWindow extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['pin_hash', 'pin_ciphertext', 'pin_version', 'credential_version'];

    protected function casts(): array
    {
        return [
            'state' => AttendanceWindowState::class,
            'pin_ciphertext' => 'encrypted',
            'scheduled_starts_at' => 'immutable_datetime',
            'scheduled_ends_at' => 'immutable_datetime',
            'correction_deadline_at' => 'immutable_datetime',
            'first_opened_at' => 'immutable_datetime',
            'late_deadline_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'roster_frozen_at' => 'immutable_datetime',
            'finalized_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'pin_version' => 'integer',
            'credential_version' => 'integer',
            'class_latitude' => 'float',
            'class_longitude' => 'float',
            'geofence_radius_meters' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $window): void {
            foreach (['class_session_id', 'assigned_tutor_id', 'assigned_tutor_user_id',
                'scheduled_starts_at', 'scheduled_ends_at', 'schedule_timezone', 'schedule_semantics',
                'correction_deadline_at', 'first_opened_at', 'late_deadline_at', 'roster_frozen_at'] as $field) {
                if ($window->getRawOriginal($field) !== null && $window->isDirty($field)) {
                    throw new LogicException('Attendance schedule, authority and opening snapshots are immutable.');
                }
            }
        });
        static::deleting(fn () => throw new LogicException('Attendance evidence cannot be deleted.'));
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function assignedTutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'assigned_tutor_id');
    }

    public function assignedTutorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_tutor_user_id');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(AttendanceRecordChange::class);
    }
}
