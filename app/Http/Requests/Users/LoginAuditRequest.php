<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates authenticated login audit event submissions used to record login timestamps
 *              and trigger Module 5 security Login Alerts.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

class LoginAuditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'device_label' => ['nullable', 'string', 'max:120'],
            'user_agent' => ['nullable', 'string', 'max:500'],
        ];
    }
}
