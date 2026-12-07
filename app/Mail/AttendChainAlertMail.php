<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management (AWS SES)
 * Description: Laravel Mailable used to transmit AttendChain academic alerts via AWS SES
 *              or configured fallback mailer.
 */

namespace App\Mail;

use App\Services\Notifications\NotificationSanitizer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AttendChainAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var array<string, mixed>
     */
    public readonly array $alertMetadata;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $alertSubject,
        public readonly string $recipientName,
        public readonly string $eventType,
        public readonly string $alertMessage,
        array $metadata = [],
    ) {
        $this->alertMetadata = $metadata;
    }

    public function envelope(): Envelope
    {
        $sanitizer = new NotificationSanitizer();
        $safeSubject = $sanitizer->sanitizeHeader($this->alertSubject, 200);

        return new Envelope(
            from: new Address(
                (string) config('attendchain.mail.from_address', 'attendchain-noreply@samsam123.name.my'),
                (string) config('attendchain.mail.from_name', 'AttendChain TAR UMT')
            ),
            subject: '[AttendChain] '.$safeSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.attendchain_alert',
            with: [
                'recipientName' => $this->recipientName,
                'eventType' => $this->eventType,
                'alertSubject' => $this->alertSubject,
                'alertMessage' => $this->alertMessage,
                'metadata' => $this->alertMetadata,
            ],
        );
    }
}
