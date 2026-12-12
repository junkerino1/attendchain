<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Eloquent ORM model for leave_requests representing student leave applications,
 *              review states, quota consumption, and integration links to Courses, Sessions, and Notifications.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveRequest extends Model
{
    public const TYPE_MEDICAL = 'medical';
    public const TYPE_COMPASSIONATE = 'compassionate';
    public const TYPE_ACADEMIC_EVENT = 'academic_event';
    public const TYPE_PERSONAL = 'personal';
    public const TYPE_OTHER = 'other';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'leave_requests';

    protected $fillable = [
        'reference_code',
        'student_id',
        'academic_term_id',
        'course_offering_id',
        'class_session_id',
        'leave_type',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'attachment_name',
        'attachment_reference',
        'status',
        'reviewed_by_user_id',
        'review_remarks',
        'reviewed_at',
        'cancelled_at',
        'attendance_synced_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'academic_term_id' => 'integer',
            'course_offering_id' => 'integer',
            'class_session_id' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'total_days' => 'integer',
            'reviewed_by_user_id' => 'integer',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'attendance_synced_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function allowedLeaveTypes(): array
    {
        return [
            self::TYPE_MEDICAL,
            self::TYPE_COMPASSIONATE,
            self::TYPE_ACADEMIC_EVENT,
            self::TYPE_PERSONAL,
            self::TYPE_OTHER,
        ];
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

    public static function humanReadableType(string $leaveType): string
    {
        return match ($leaveType) {
            self::TYPE_MEDICAL => 'Medical Leave',
            self::TYPE_COMPASSIONATE => 'Compassionate / Emergency',
            self::TYPE_ACADEMIC_EVENT => 'Academic / University Event',
            self::TYPE_PERSONAL => 'Personal Leave',
            default => 'Other Leave',
        };
    }

    public function hasServerStoredAttachment(): bool
    {
        $attachment = is_array($this->metadata) ? ($this->metadata['attachment'] ?? null) : null;
        $path = $this->attachment_reference;

        return is_array($attachment)
            && is_string($path)
            && str_starts_with($path, 'leave-attachments/')
            && ! str_contains($path, '..')
            && is_string($attachment['disk'] ?? null)
            && ($attachment['disk'] ?? '') !== ''
            && is_string($attachment['mime_type'] ?? null)
            && is_numeric($attachment['size_bytes'] ?? null)
            && (int) $attachment['size_bytes'] >= 0
            && (! isset($attachment['path']) || $attachment['path'] === $path);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(NotificationRecord::class, 'leave_request_id');
    }

    public function scopeForStudent(Builder $query, int $studentId): Builder
    {
        return $query->where('student_id', $studentId);
    }

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        if ($status === null || $status === '') {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function scopeOfLeaveType(Builder $query, ?string $leaveType): Builder
    {
        if ($leaveType === null || $leaveType === '') {
            return $query;
        }

        return $query->where('leave_type', $leaveType);
    }
}
