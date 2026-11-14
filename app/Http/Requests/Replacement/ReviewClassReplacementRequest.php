<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Validates Faculty Admin approve/reject remarks and Tutor cancellation reasons on ClassReplacementRequests.
 */

namespace App\Http\Requests\Replacement;

use Illuminate\Foundation\Http\FormRequest;

class ReviewClassReplacementRequest extends FormRequest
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
        $isRejection = str_ends_with((string) $this->path(), '/reject');

        return [
            'review_remarks' => [
                $isRejection ? 'required' : 'nullable',
                'string',
                'min:3',
                'max:1000',
            ],
        ];
    }
}
