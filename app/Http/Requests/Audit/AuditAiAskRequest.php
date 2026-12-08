<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: FormRequest validating natural-language forensic audit questions and optional
 *              log scope filters for grounded AI Q&A.
 */

namespace App\Http\Requests\Audit;

use App\Models\Log;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditAiAskRequest extends FormRequest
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
            'question' => ['required', 'string', 'min:3', 'max:500'],
            'module' => ['nullable', 'string', 'max:60'],
            'event_type' => ['nullable', 'string', 'max:80'],
            'verification_status' => ['nullable', 'string', Rule::in(Log::VERIFICATION_STATUSES)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'tier' => ['nullable', 'string', Rule::in(['fast', 'deep'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:80'],
        ];
    }
}
