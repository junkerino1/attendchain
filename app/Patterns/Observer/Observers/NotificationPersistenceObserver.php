<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Concrete Observer that sanitizes and persists academic alert events into the
 *              notifications table via Eloquent ORM.
 */

namespace App\Patterns\Observer\Observers;

use App\Models\NotificationRecord;
use App\Patterns\Observer\Contracts\AcademicEventObserverInterface;
use App\Patterns\Observer\Events\AcademicEvent;
use App\Services\Notifications\NotificationSanitizer;

class NotificationPersistenceObserver implements AcademicEventObserverInterface
{
    public function __construct(
        private readonly NotificationSanitizer $sanitizer
    ) {
    }

    public function update(AcademicEvent $event): void
    {
        $initialStatus = $event->channel === NotificationRecord::CHANNEL_IN_APP
            ? NotificationRecord::STATUS_SENT
            : NotificationRecord::STATUS_PENDING;

        $record = NotificationRecord::query()->create([
            'recipient_user_id' => $event->recipientUserId,
            'student_id' => $event->studentId,
            'course_offering_id' => $event->courseOfferingId,
            'leave_request_id' => $event->leaveRequestId,
            'class_replacement_request_id' => $event->classReplacementRequestId,
            'event_type' => $event->eventType,
            'channel' => $event->channel,
            'recipient_email' => $this->sanitizer->sanitizeHeader($event->recipientEmail, 255),
            'subject' => $this->sanitizer->sanitizeHeader($event->subject, 255),
            'message' => $this->sanitizer->sanitizeBody($event->message),
            'metadata' => $this->sanitizer->sanitizeMetadata($event->metadata),
            'status' => $initialStatus,
            'sent_at' => $initialStatus === NotificationRecord::STATUS_SENT ? now() : null,
        ]);

        $event->notificationRecord = $record;
    }
}
