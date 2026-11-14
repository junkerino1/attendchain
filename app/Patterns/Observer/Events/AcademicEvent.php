<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Event payload object passed from AcademicEventSubject to attached observers.
 */

namespace App\Patterns\Observer\Events;

use App\Models\NotificationRecord;

class AcademicEvent
{
    public ?NotificationRecord $notificationRecord = null;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $eventType,
        public readonly int $recipientUserId,
        public readonly string $recipientEmail,
        public readonly string $recipientName,
        public readonly string $subject,
        public readonly string $message,
        public readonly string $channel = NotificationRecord::CHANNEL_BOTH,
        public readonly ?int $studentId = null,
        public readonly ?int $courseOfferingId = null,
        public readonly ?int $academicTermId = null,
        public readonly ?int $leaveRequestId = null,
        public readonly ?int $classReplacementRequestId = null,
        public readonly array $metadata = [],
    ) {
    }
}
