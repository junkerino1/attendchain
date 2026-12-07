<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates query filters and pagination parameters for listing parent-student link invitations.
 */

namespace App\Http\Requests\Users;

use App\Models\ParentLinkInvitation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListParentInvitationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('status'))) {
            $trimmedStatus = strtolower(trim($this->input('status')));
            $updates['status'] = $trimmedStatus === '' ? null : $trimmedStatus;
        }

        if (is_string($this->input('parent_email'))) {
            $trimmedEmail = strtolower(trim($this->input('parent_email')));
            $updates['parent_email'] = $trimmedEmail === '' ? null : $trimmedEmail;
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
            'status' => ['nullable', 'string', Rule::in(ParentLinkInvitation::STATUSES)],
            'student_id' => ['nullable', 'integer', 'min:1'],
            'parent_email' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
