<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Web Services (API Resource)
 * Description: Transforms NotificationRecord Eloquent models into consistent JSON API payloads.
 */

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\NotificationRecord */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'recipient_user_id' => $this->recipient_user_id,
            'recipient_email' => $this->recipient_email,
            'student_id' => $this->student_id,
            'course_offering_id' => $this->course_offering_id,
            'leave_request_id' => $this->leave_request_id,
            'class_replacement_request_id' => $this->class_replacement_request_id,
            'event_type' => $this->event_type,
            'channel' => $this->channel,
            'subject' => $this->subject,
            'message' => $this->message,
            'metadata' => $this->metadata ?? [],
            'status' => $this->status,
            'ses_message_id' => $this->ses_message_id,
            'error_message' => $this->error_message,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'read_at' => $this->read_at?->toIso8601String(),
            'is_read' => $this->isRead(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
