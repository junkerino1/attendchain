<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Eloquent ORM model representing an in-app and/or AWS SES email notification.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationRecord extends Model
{
    public const EVENT_ENROLLMENT = 'enrollment';
    public const EVENT_LOW_ATTENDANCE = 'low_attendance';
    public const EVENT_LEAVE_DECISION = 'leave_decision';
    public const EVENT_REPLACEMENT_DECISION = 'replacement_decision';
    public const EVENT_LOGIN_ALERT = 'login_alert';

    public const EVENT_TYPES = [
        self::EVENT_ENROLLMENT,
        self::EVENT_LOW_ATTENDANCE,
        self::EVENT_LEAVE_DECISION,
        self::EVENT_REPLACEMENT_DECISION,
        self::EVENT_LOGIN_ALERT,
    ];

    public const CHANNEL_EMAIL_SES = 'email_ses';
    public const CHANNEL_IN_APP = 'in_app';
    public const CHANNEL_BOTH = 'both';

    public const CHANNELS = [
        self::CHANNEL_EMAIL_SES,
        self::CHANNEL_IN_APP,
        self::CHANNEL_BOTH,
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_SENT,
        self::STATUS_FAILED,
    ];

    protected $table = 'notifications';

    protected $fillable = [
        'recipient_user_id',
        'student_id',
        'course_offering_id',
        'leave_request_id',
        'class_replacement_request_id',
        'event_type',
        'channel',
        'recipient_email',
        'subject',
        'message',
        'metadata',
        'status',
        'ses_message_id',
        'error_message',
        'sent_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'recipient_user_id' => 'integer',
            'student_id' => 'integer',
            'course_offering_id' => 'integer',
            'leave_request_id' => 'integer',
            'class_replacement_request_id' => 'integer',
            'metadata' => 'array',
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function lowAttendanceAlertLogs(): HasMany
    {
        return $this->hasMany(LowAttendanceAlertLog::class, 'notification_id');
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class, 'leave_request_id');
    }

    public function classReplacementRequest(): BelongsTo
    {
        return $this->belongsTo(ClassReplacementRequest::class, 'class_replacement_request_id');
    }

    public function scopeForRecipient(Builder $query, int $userId): Builder
    {
        return $query->where('recipient_user_id', $userId);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function scopeOfEventType(Builder $query, ?string $eventType): Builder
    {
        if ($eventType === null || $eventType === '') {
            return $query;
        }

        return $query->where('event_type', $eventType);
    }

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        if ($status === null || $status === '') {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
