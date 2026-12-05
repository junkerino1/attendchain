<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: FormRequest validating authenticated user and internal-service requests
 *              to record a new blockchain-anchored audit log entry.
 */

namespace App\Http\Requests\Audit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('attendchain_internal_service') === true
            || $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $requiresActorId = $this->attributes->get('attendchain_internal_service') === true
            && $this->user() === null;

        return [
            'actor_user_id' => [
                Rule::requiredIf($requiresActorId),
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'module' => ['required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9._\- ]+$/'],
            'event_type' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9._\-:]+$/'],
            'action' => ['required', 'string', 'min:3', 'max:500'],
            'payload' => ['nullable', 'array'],
            'request_id' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9._\-:]+$/'],
            'timestamp' => ['nullable', 'string', 'max:40'],
            'anchor_on_blockchain' => ['nullable', 'boolean'],
            'generate_ai_summary' => ['nullable', 'boolean'],
        ];
    }
}
