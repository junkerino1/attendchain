<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates administrator requests to directly link an active parent account to a student.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

class DirectParentLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $trimmed = trim($this->input('note'));
            $this->merge(['note' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'parent_user_id' => ['required', 'integer', 'min:1', 'exists:users,id'],
            'student_id' => ['required', 'integer', 'min:1', 'exists:students,id'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
