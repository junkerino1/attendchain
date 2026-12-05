<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: FormRequest validating audit log verification requests.
 */

namespace App\Http\Requests\Audit;

use Illuminate\Foundation\Http\FormRequest;

class VerifyAuditLogRequest extends FormRequest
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
            'request_id' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9._\-:]+$/'],
            'timestamp' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
