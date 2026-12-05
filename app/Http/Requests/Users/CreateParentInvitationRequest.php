<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates requests to create a single-use, time-limited parent-student link invitation.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

class CreateParentInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('parent_email'))) {
            $trimmed = strtolower(trim($this->input('parent_email')));
            $this->merge(['parent_email' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'parent_email' => ['nullable', 'string', 'email', 'max:255'],
            'ttl_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
        ];
    }
}
