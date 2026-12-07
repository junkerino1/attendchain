<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Shared S3 Media & Document Storage (Images & PDFs)
 * Description: Server-side validation for image and PDF uploads to AWS S3 (strict file types + 10MB cap).
 */

declare(strict_types=1);

namespace App\Http\Requests\Media;

use App\Services\Storage\S3MediaStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadMediaRequest extends FormRequest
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
            'file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,gif,pdf',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif,application/pdf',
                'max:'.S3MediaStorageService::MAX_FILE_SIZE_KB,
            ],
            'folder' => [
                'nullable',
                'string',
                Rule::in(S3MediaStorageService::PUBLIC_MEDIA_DIRECTORIES),
            ],
            'request_id' => ['nullable', 'string', 'max:64'],
            'timestamp' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => 'Only image (JPG, JPEG, PNG, WEBP, GIF) and PDF files are allowed.',
            'file.mimetypes' => 'The uploaded file MIME type must be a valid image (JPEG, PNG, WEBP, GIF) or PDF.',
            'file.max' => 'The uploaded file size must not exceed 10 MB.',
        ];
    }
}
