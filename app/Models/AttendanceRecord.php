<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Models;

use App\Enums\AttendanceOutcome;
use App\Enums\AttendanceVerificationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class AttendanceRecord extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'check_in_ip',
        'check_in_user_agent',
        'check_in_latitude',
        'check_in_longitude',
        'check_in_location_accuracy_meters',
        'distance_from_class_meters',
        'is_flagged',
        'flag_reasons',
        'flag_details',
    ];

    protected function casts(): array
    {
        return [
            'outcome' => AttendanceOutcome::class,
            'verification_status' => AttendanceVerificationStatus::class,
            'academic_snapshot' => 'array',
            'checked_in_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'version' => 'integer',
            'check_in_latitude' => 'float',
            'check_in_longitude' => 'float',
            'check_in_location_accuracy_meters' => 'float',
            'distance_from_class_meters' => 'float',
            'is_flagged' => 'boolean',
            'flag_reasons' => 'array',
            'flag_details' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            foreach (['attendance_window_id', 'class_session_id', 'student_id', 'student_group_id',
                'academic_group_id', 'faculty_id', 'academic_snapshot'] as $field) {
                if ($record->isDirty($field)) {
                    throw new LogicException('Frozen roster membership is immutable.');
                }
            }
        });
        static::deleting(fn () => throw new LogicException('Attendance evidence cannot be deleted.'));
    }

    public function window(): BelongsTo
    {
        return $this->belongsTo(AttendanceWindow::class, 'attendance_window_id');
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function studentGroup(): BelongsTo
    {
        return $this->belongsTo(StudentGroup::class);
    }

    public function academicGroup(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(AttendanceRecordChange::class);
    }

    public function scopeForStudent(Builder $query, int $studentId): Builder
    {
        return $query->where('student_id', $studentId);
    }
}
