<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: FormRequest validating filter, tier, and sample-limit parameters for
 *              generating an AI forensic digest across audit logs.
 */

namespace App\Http\Requests\Audit;

use App\Models\Log;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditAiDigestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'module' => ['nullable', 'string', 'max:60'],
            'event_type' => ['nullable', 'string', 'max:80'],
            'verification_status' => ['nullable', 'string', Rule::in(Log::VERIFICATION_STATUSES)],
            'actor_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:120'],
            'tier' => ['nullable', 'string', Rule::in(['fast', 'deep'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
