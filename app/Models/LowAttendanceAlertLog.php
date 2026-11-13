<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Eloquent ORM model tracking dispatched low-attendance warnings to enforce
 *              per-student, per-course-offering cooldown deduplication.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LowAttendanceAlertLog extends Model
{
    protected $table = 'low_attendance_alert_logs';

    protected $fillable = [
        'student_id',
        'course_offering_id',
        'academic_term_id',
        'notification_id',
        'attendance_percentage',
        'late_count',
        'absent_count',
        'triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'course_offering_id' => 'integer',
            'academic_term_id' => 'integer',
            'notification_id' => 'integer',
            'attendance_percentage' => 'float',
            'late_count' => 'integer',
            'absent_count' => 'integer',
            'triggered_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(NotificationRecord::class, 'notification_id');
    }

    public function scopeWithinCooldown(
        Builder $query,
        int $studentId,
        int $courseOfferingId,
        int $academicTermId,
        int $cooldownDays
    ): Builder {
        return $query
            ->where('student_id', $studentId)
            ->where('course_offering_id', $courseOfferingId)
            ->where('academic_term_id', $academicTermId)
            ->where('triggered_at', '>=', now()->subDays($cooldownDays));
    }
}
