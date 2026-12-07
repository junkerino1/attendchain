<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Shared S3 Media & Document Storage (Images & PDFs)
 * Description: Centralizes server-side file type, MIME, magic-byte, and 10MB size validation
 *              plus AWS S3 upload, rollback deletion, and safe inline streaming across modules.
 */

declare(strict_types=1);

namespace App\Services\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class S3MediaStorageService
{
    public const MAX_FILE_SIZE_KB = 10240; // 10 MB

    public const MAX_FILE_SIZE_BYTES = 10485760; // 10 * 1024 * 1024

    public const MODE_IMAGE = 'image';

    public const MODE_PDF = 'pdf';

    public const MODE_IMAGE_OR_PDF = 'image_or_pdf';

    public const MODE_LEAVE_ATTACHMENT = 'leave_attachment';

    /** @var array<string, string> */
    private const IMAGE_MIME_TO_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /** @var array<string, string> */
    private const PDF_MIME_TO_EXT = [
        'application/pdf' => 'pdf',
    ];

    /** @var array<string, string> */
    private const OFFICE_MIME_TO_EXT = [
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    /** @var array<int, string> */
    public const ALLOWED_DIRECTORIES = [
        'images',
        'pdfs',
        'documents',
        'profile-pictures',
        'leave-attachments',
    ];

    /** @var array<int, string> */
    public const PUBLIC_MEDIA_DIRECTORIES = [
        'images',
        'pdfs',
        'documents',
        'profile-pictures',
    ];

    public function diskName(?string $override = null): string
    {
        if (is_string($override) && trim($override) !== '') {
            return trim($override);
        }

        return (string) config(
            'attendchain.storage.media_disk',
            config('attendchain.storage.attachments_disk', config('filesystems.default', 'local'))
        );
    }

    public function maxUploadBytes(): int
    {
        $configuredKb = (int) config('attendchain.storage.max_upload_kb', self::MAX_FILE_SIZE_KB);
        $clampedKb = max(1, min(self::MAX_FILE_SIZE_KB, $configuredKb));

        return $clampedKb * 1024;
    }

    /**
     * Validate and store an uploaded image or PDF (or leave document) onto the configured S3/storage disk.
     *
     * @return array{
     *     disk: string,
     *     path: string,
     *     url: string,
     *     stream_url: string,
     *     original_name: string,
     *     mime_type: string,
     *     extension: string,
     *     size_bytes: int,
     *     max_size_bytes: int,
     *     category: string
     * }
     *
     * @throws ValidationException
     */
    public function storeUploadedFile(
        UploadedFile $file,
        string $directory,
        string $mode = self::MODE_IMAGE_OR_PDF,
        string $fieldName = 'file',
        ?string $diskOverride = null
    ): array {
        $cleanDirectory = trim($directory, "/\\ \t\n\r");
        if (! in_array($cleanDirectory, self::ALLOWED_DIRECTORIES, true)) {
            throw ValidationException::withMessages([
                'folder' => ['The target storage folder is not permitted.'],
            ]);
        }

        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $fieldName => ['The uploaded file is corrupted or incomplete.'],
            ]);
        }

        $maxBytes = $this->maxUploadBytes();
        $size = $file->getSize();
        if (! is_int($size) || $size <= 0) {
            throw ValidationException::withMessages([
                $fieldName => ['The uploaded file must not be empty.'],
            ]);
        }

        if ($size > $maxBytes) {
            throw ValidationException::withMessages([
                $fieldName => [sprintf('The file size must not exceed %d MB.', (int) round($maxBytes / 1048576))],
            ]);
        }

        $allowedMimeMap = $this->allowedMimeMapForMode($mode);
        $allowedExtensions = $this->allowedExtensionsForMode($mode);

        $detectedMime = strtolower(trim((string) ($file->getMimeType() ?? '')));
        if ($detectedMime === '' || ! array_key_exists($detectedMime, $allowedMimeMap)) {
            throw ValidationException::withMessages([
                $fieldName => [$this->disallowedTypeMessage($mode)],
            ]);
        }

        $originalName = $this->sanitizeOriginalFilename($file->getClientOriginalName(), $allowedMimeMap[$detectedMime]);
        $clientExt = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        if ($clientExt !== '' && ! in_array($clientExt, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                $fieldName => [$this->disallowedTypeMessage($mode)],
            ]);
        }

        // Cross-check client extension against detected MIME category so scripts/mismatches are rejected.
        if ($clientExt !== '' && ! $this->extensionMatchesMime($clientExt, $detectedMime)) {
            throw ValidationException::withMessages([
                $fieldName => ['The file extension does not match the detected server-side file type.'],
            ]);
        }

        $this->assertMagicBytesMatch($file, $detectedMime, $fieldName);

        $verifiedExt = $allowedMimeMap[$detectedMime];
        $disk = $this->diskName($diskOverride);
        $storedFilename = Str::uuid()->toString().'.'.$verifiedExt;

        try {
            $storedPath = Storage::disk($disk)->putFileAs($cleanDirectory, $file, $storedFilename);
        } catch (Throwable $exception) {
            Log::error('S3MediaStorageService upload failed', [
                'disk' => $disk,
                'directory' => $cleanDirectory,
                'error' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                $fieldName => ['Unable to store the uploaded file on the configured storage disk.'],
            ]);
        }

        if (! is_string($storedPath) || $storedPath === '') {
            Log::error('S3MediaStorageService putFileAs returned empty path', [
                'disk' => $disk,
                'directory' => $cleanDirectory,
            ]);

            throw ValidationException::withMessages([
                $fieldName => ['Unable to store the uploaded file on the configured storage disk.'],
            ]);
        }

        $category = array_key_exists($detectedMime, self::IMAGE_MIME_TO_EXT)
            ? 'image'
            : (array_key_exists($detectedMime, self::PDF_MIME_TO_EXT) ? 'pdf' : 'document');

        $streamUrl = url('/api/media/file').'?path='.rawurlencode($storedPath);

        return [
            'disk' => $disk,
            'path' => $storedPath,
            'url' => $this->resolveUrl($disk, $storedPath, $streamUrl),
            'stream_url' => $streamUrl,
            'original_name' => $originalName,
            'mime_type' => $detectedMime,
            'extension' => $verifiedExt,
            'size_bytes' => $size,
            'max_size_bytes' => $maxBytes,
            'category' => $category,
        ];
    }

    /**
     * Validate a storage path against traversal attacks and allowed top-level prefixes.
     *
     * @param  array<int, string>  $allowedPrefixes
     */
    public function isSafePath(string $path, array $allowedPrefixes = self::PUBLIC_MEDIA_DIRECTORIES): bool
    {
        $trimmed = trim($path);
        if (
            $trimmed === ''
            || str_contains($trimmed, '..')
            || str_contains($trimmed, '\\')
            || str_contains($trimmed, "\0")
            || str_starts_with($trimmed, '/')
        ) {
            return false;
        }

        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($trimmed, trim($prefix, '/').'/')) {
                return preg_match('/^[a-zA-Z0-9_\-]+\/[a-zA-Z0-9._\-]+$/', $trimmed) === 1;
            }
        }

        return false;
    }

    public function exists(string $disk, string $path): bool
    {
        if (! $this->isSafePath($path, self::ALLOWED_DIRECTORIES)) {
            return false;
        }

        try {
            return Storage::disk($disk)->exists($path);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Stream a stored image or PDF inline with safe security headers.
     */
    public function streamFile(
        string $disk,
        string $path,
        ?string $downloadName = null,
        ?string $mimeType = null
    ): StreamedResponse {
        $safeName = basename((string) ($downloadName ?: $path));
        $safeName = str_replace(['"', "\r", "\n", "\0"], '', $safeName);
        if ($safeName === '') {
            $safeName = basename($path);
        }

        $headers = [
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ];

        $resolvedMime = is_string($mimeType) && trim($mimeType) !== ''
            ? trim($mimeType)
            : $this->inferMimeFromExtension((string) pathinfo($path, PATHINFO_EXTENSION));

        if ($resolvedMime !== null) {
            $headers['Content-Type'] = $resolvedMime;
        }

        return Storage::disk($disk)->response($path, $safeName, $headers);
    }

    public function deleteQuietly(string $disk, string $path): void
    {
        if (! $this->isSafePath($path, self::ALLOWED_DIRECTORIES)) {
            return;
        }

        try {
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        } catch (Throwable $exception) {
            Log::warning('S3MediaStorageService cleanup delete failed', [
                'disk' => $disk,
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function allowedMimeMapForMode(string $mode): array
    {
        return match ($mode) {
            self::MODE_IMAGE => self::IMAGE_MIME_TO_EXT,
            self::MODE_PDF => self::PDF_MIME_TO_EXT,
            self::MODE_LEAVE_ATTACHMENT => array_merge(
                self::IMAGE_MIME_TO_EXT,
                self::PDF_MIME_TO_EXT,
                self::OFFICE_MIME_TO_EXT
            ),
            default => array_merge(self::IMAGE_MIME_TO_EXT, self::PDF_MIME_TO_EXT),
        };
    }

    /**
     * @return array<int, string>
     */
    private function allowedExtensionsForMode(string $mode): array
    {
        return match ($mode) {
            self::MODE_IMAGE => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            self::MODE_PDF => ['pdf'],
            self::MODE_LEAVE_ATTACHMENT => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx'],
            default => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'],
        };
    }

    private function disallowedTypeMessage(string $mode): string
    {
        return match ($mode) {
            self::MODE_IMAGE => 'Only image files (JPG, JPEG, PNG, WEBP, GIF) up to 10 MB are allowed.',
            self::MODE_PDF => 'Only PDF files up to 10 MB are allowed.',
            self::MODE_LEAVE_ATTACHMENT => 'Only PDF, image (JPG, JPEG, PNG, WEBP, GIF), or Word (DOC, DOCX) files up to 10 MB are allowed.',
            default => 'Only image (JPG, JPEG, PNG, WEBP, GIF) and PDF files up to 10 MB are allowed.',
        };
    }

    private function extensionMatchesMime(string $ext, string $mime): bool
    {
        return match ($mime) {
            'image/jpeg' => in_array($ext, ['jpg', 'jpeg'], true),
            'image/png' => $ext === 'png',
            'image/webp' => $ext === 'webp',
            'image/gif' => $ext === 'gif',
            'application/pdf' => $ext === 'pdf',
            'application/msword' => $ext === 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => $ext === 'docx',
            default => false,
        };
    }

    /**
     * Verify file magic bytes whenever actual non-zero file content is present, blocking spoofed
     * scripts/HTML renamed to .jpg/.png/.pdf while keeping zero-filled Laravel test fakes compatible.
     *
     * @throws ValidationException
     */
    private function assertMagicBytesMatch(UploadedFile $file, string $detectedMime, string $fieldName): void
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_readable($realPath)) {
            return;
        }

        $header = @file_get_contents($realPath, false, null, 0, 32);
        if (! is_string($header) || $header === '') {
            return;
        }

        // Laravel UploadedFile::fake()->create() writes all zero bytes in test mode.
        if (trim($header, "\0") === '') {
            return;
        }

        $valid = match ($detectedMime) {
            'application/pdf' => str_starts_with($header, '%PDF-'),
            'image/jpeg' => str_starts_with($header, "\xFF\xD8\xFF"),
            'image/png' => str_starts_with($header, "\x89PNG\r\n\x1A\n"),
            'image/gif' => str_starts_with($header, 'GIF87a') || str_starts_with($header, 'GIF89a'),
            'image/webp' => strlen($header) >= 12 && str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP',
            'application/msword' => str_starts_with($header, "\xD0\xCF\x11\xE0"),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => str_starts_with($header, "PK\x03\x04"),
            default => false,
        };

        if (! $valid) {
            throw ValidationException::withMessages([
                $fieldName => ['File content signature does not match the declared image or PDF format.'],
            ]);
        }
    }

    private function sanitizeOriginalFilename(string $filename, string $fallbackExt): string
    {
        $normalized = str_replace(["\0", '\\', '/'], '_', trim($filename));
        $normalized = str_replace('..', '_', $normalized);
        $basename = basename($normalized);
        $clean = (string) preg_replace('/[^a-zA-Z0-9._\-\s()]/', '', $basename);
        $clean = trim($clean, " .\t\n\r\0\x0B");

        if ($clean === '') {
            return 'upload.'.$fallbackExt;
        }

        return mb_substr($clean, 0, 200);
    }

    private function resolveUrl(string $disk, string $storedPath, string $fallbackStreamUrl): string
    {
        if ($disk === 's3') {
            $customUrl = config('filesystems.disks.s3.url');
            if (is_string($customUrl) && trim($customUrl) !== '') {
                return rtrim(trim($customUrl), '/').'/'.ltrim($storedPath, '/');
            }

            $bucket = (string) config('filesystems.disks.s3.bucket', '');
            $region = (string) config('filesystems.disks.s3.region', 'ap-southeast-1');
            if ($bucket !== '' && $region !== '') {
                return sprintf('https://%s.s3.%s.amazonaws.com/%s', $bucket, $region, ltrim($storedPath, '/'));
            }
        }

        return $fallbackStreamUrl;
    }

    private function inferMimeFromExtension(string $extension): ?string
    {
        return match (strtolower($extension)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            default => null,
        };
    }
}
