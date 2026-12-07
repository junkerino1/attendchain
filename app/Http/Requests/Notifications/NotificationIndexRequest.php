<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Secure Coding (Input Validation)
 * Description: Validates filter parameters when listing user or admin notification logs.
 */

namespace App\Http\Requests\Notifications;

use App\Models\NotificationRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NotificationIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'event_type' => ['nullable', 'string', Rule::in(NotificationRecord::EVENT_TYPES)],
            'status' => ['nullable', 'string', Rule::in(NotificationRecord::STATUSES)],
            'unread_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'scope' => ['nullable', 'string', 'in:mine,all'],
            'request_id' => ['nullable', 'string', 'max:64'],
            'timestamp' => ['nullable', 'date'],
        ];
    }
}
