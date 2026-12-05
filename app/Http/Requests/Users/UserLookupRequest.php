<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates query parameters for inter-module and admin/self canonical user role lookups.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

class UserLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required_without:email', 'nullable', 'integer', 'min:1'],
            'email' => ['required_without:user_id', 'nullable', 'string', 'email', 'max:255'],
        ];
    }
}
