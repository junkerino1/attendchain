<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Eloquent ORM model for class_replacement_requests representing tutor requests
 *              to reschedule or make up a ClassSession at a proposed date, time slot, and venue.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassReplacementRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'class_replacement_requests';

    protected $fillable = [
        'reference_code',
        'class_session_id',
        'replacement_session_id',
        'tutor_id',
        'teacher_id',
        'course_offering_id',
        'proposed_venue_id',
        'proposed_date',
        'proposed_start_time',
        'proposed_end_time',
        'reason',
        'status',
        'has_venue_conflict',
        'has_tutor_conflict',
        'reviewed_by_user_id',
        'review_remarks',
        'reviewed_at',
        'cancelled_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'class_session_id' => 'integer',
            'replacement_session_id' => 'integer',
            'tutor_id' => 'integer',
            'course_offering_id' => 'integer',
            'proposed_venue_id' => 'integer',
            'proposed_date' => 'date',
            'has_venue_conflict' => 'boolean',
            'has_tutor_conflict' => 'boolean',
            'reviewed_by_user_id' => 'integer',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function getTeacherIdAttribute(): ?int
    {
        return isset($this->attributes['tutor_id']) ? (int) $this->attributes['tutor_id'] : null;
    }

    public function setTeacherIdAttribute(?int $value): void
    {
        $this->attributes['tutor_id'] = $value;
    }

    /**
     * @return array<int, string>
     */
    public static function allowedStatuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_CANCELLED,
        ];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function replacementSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'replacement_session_id');
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'tutor_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'tutor_id');
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function proposedVenue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'proposed_venue_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(NotificationRecord::class, 'class_replacement_request_id');
    }

    public function scopeForTutor(Builder $query, int $tutorId): Builder
    {
        return $query->where('tutor_id', $tutorId);
    }

    public function scopeForTeacher(Builder $query, int $tutorId): Builder
    {
        return $query->where('tutor_id', $tutorId);
    }

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        if ($status === null || $status === '') {
            return $query;
        }

        return $query->where('status', $status);
    }
}
