<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Concrete Observer recording low-attendance cooldown logs via Eloquent ORM so
 *              repeated alerts are throttled within alert_cooldown_days.
 */

namespace App\Patterns\Observer\Observers;

use App\Models\LowAttendanceAlertLog;
use App\Models\NotificationRecord;
use App\Patterns\Observer\Contracts\AcademicEventObserverInterface;
use App\Patterns\Observer\Events\AcademicEvent;

class LowAttendanceCooldownObserver implements AcademicEventObserverInterface
{
    public function update(AcademicEvent $event): void
    {
        if ($event->eventType !== NotificationRecord::EVENT_LOW_ATTENDANCE) {
            return;
        }

        if ($event->studentId === null || $event->courseOfferingId === null || $event->academicTermId === null) {
            return;
        }

        $record = $event->notificationRecord;
        if ($record !== null && $record->status === NotificationRecord::STATUS_FAILED) {
            return;
        }

        LowAttendanceAlertLog::query()->create([
            'student_id' => $event->studentId,
            'course_offering_id' => $event->courseOfferingId,
            'academic_term_id' => $event->academicTermId,
            'notification_id' => $record?->id,
            'attendance_percentage' => (float) ($event->metadata['attendance_percentage'] ?? 0.0),
            'late_count' => (int) ($event->metadata['late_count'] ?? 0),
            'absent_count' => (int) ($event->metadata['absent_count'] ?? 0),
            'triggered_at' => now(),
        ]);
    }
}
