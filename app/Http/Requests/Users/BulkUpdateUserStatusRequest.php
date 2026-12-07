<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates administrator requests to bulk-update lifecycle statuses for multiple user accounts.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateUserStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('status'))) {
            $updates['status'] = strtolower(trim($this->input('status')));
        }

        if (is_string($this->input('reason'))) {
            $trimmed = trim($this->input('reason'));
            $updates['reason'] = $trimmed === '' ? null : $trimmed;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['required', 'integer', 'min:1', 'distinct', 'exists:users,id'],
            'status' => ['required', 'string', Rule::in(['active', 'pending', 'suspended'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
