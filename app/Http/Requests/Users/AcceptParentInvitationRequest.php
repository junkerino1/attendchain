<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates parent requests to redeem a single-use parent-student link invitation code.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

class AcceptParentInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawCode = $this->input('invite_code', $this->input('code'));
        if (is_string($rawCode)) {
            $this->merge([
                'invite_code' => strtoupper(trim($rawCode)),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invite_code' => ['required', 'string', 'min:6', 'max:64', 'regex:/^[A-Z0-9\-]+$/'],
        ];
    }
}
