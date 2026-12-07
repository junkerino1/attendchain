<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Validates profile update payloads using a strict allowlist (name, profile_picture_url)
 *              to prevent mass-assignment privilege escalation.
 */

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUserProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * Only non-privileged profile attributes are accepted by validated().
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'profile_picture_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'profile_picture' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,gif',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
                'max:10240',
            ],
        ];
    }
}
