<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management (AWS SES)
 * Description: Concrete Observer that sends alert emails via Laravel Mail (AWS SES transport)
 *              and updates delivery status and SES message ID via Eloquent ORM.
 */

namespace App\Patterns\Observer\Observers;

use App\Mail\AttendChainAlertMail;
use App\Models\NotificationRecord;
use App\Patterns\Observer\Contracts\AcademicEventObserverInterface;
use App\Patterns\Observer\Events\AcademicEvent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AwsSesEmailObserver implements AcademicEventObserverInterface
{
    public function update(AcademicEvent $event): void
    {
        if ($event->channel === NotificationRecord::CHANNEL_IN_APP) {
            return;
        }

        $record = $event->notificationRecord;
        $subject = $record?->subject ?? $event->subject;
        $message = $record?->message ?? $event->message;
        $metadata = $record?->metadata ?? $event->metadata;
        $recipientEmail = $record?->recipient_email ?? $event->recipientEmail;

        $mailerName = (string) config('attendchain.mail.mailer', config('mail.default', 'log'));

        try {
            $sentMessage = Mail::mailer($mailerName)
                ->to($recipientEmail)
                ->send(new AttendChainAlertMail(
                    alertSubject: $subject,
                    recipientName: $event->recipientName,
                    eventType: $event->eventType,
                    alertMessage: $message,
                    metadata: is_array($metadata) ? $metadata : [],
                ));

            $messageId = null;
            if ($sentMessage !== null && method_exists($sentMessage, 'getMessageId')) {
                $messageId = $sentMessage->getMessageId();
            }

            if ($record !== null) {
                $record->update([
                    'status' => NotificationRecord::STATUS_SENT,
                    'ses_message_id' => $messageId ?: 'local-'.uniqid(),
                    'error_message' => null,
                    'sent_at' => now(),
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('AWS SES notification dispatch failed', [
                'notification_id' => $record?->id,
                'event_type' => $event->eventType,
                'error' => $exception->getMessage(),
            ]);

            if ($record !== null) {
                $record->update([
                    'status' => NotificationRecord::STATUS_FAILED,
                    'error_message' => mb_substr($exception->getMessage(), 0, 1000),
                ]);
            }
        }
    }
}
