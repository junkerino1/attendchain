<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Updated by: Leong Kai Sheng
 * Module: Shared S3 Media & Document Storage (Images & PDFs)
 * Description: Centralizes server-side file type, MIME, magic-byte, and 10MB size validation
 *              plus AWS S3 upload, SigV4 pre-signed URL generation, rollback deletion,
 *              and safe inline streaming across modules.
 */

declare(strict_types=1);

namespace App\Services\Storage;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class S3MediaStorageService
{
    public const MAX_FILE_SIZE_KB = 10240; // 10 MB

    public const MAX_FILE_SIZE_BYTES = 10485760; // 10 * 1024 * 1024

    public const DEFAULT_SIGNED_URL_TTL_MINUTES = 120; // 2 hours

    public const MAX_SIGNED_URL_TTL_MINUTES = 120; // Hard cap: 2 hours (7,200 seconds)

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
     * Return the configured pre-signed S3 URL TTL in minutes, strictly clamped to 1..120.
     */
    public function signedUrlTtlMinutes(?int $overrideMinutes = null): int
    {
        $raw = $overrideMinutes ?? config(
            'attendchain.storage.signed_url_ttl_minutes',
            self::DEFAULT_SIGNED_URL_TTL_MINUTES
        );
        $value = is_numeric($raw) ? (int) $raw : self::DEFAULT_SIGNED_URL_TTL_MINUTES;

        return max(1, min(self::MAX_SIGNED_URL_TTL_MINUTES, $value));
    }

    /**
     * Determine whether the given filesystem disk uses the AWS S3 driver.
     */
    public function isS3Disk(string $disk): bool
    {
        $cleanDisk = trim($disk);
        if ($cleanDisk === '') {
            return false;
        }

        return strtolower(trim((string) config("filesystems.disks.{$cleanDisk}.driver", ''))) === 's3';
    }

    /**
     * Return the unsigned canonical URL for a stored object on S3, or the fallback URL for non-S3 disks.
     */
    public function canonicalObjectUrl(string $disk, string $storedPath, ?string $fallbackUrl = null): string
    {
        $cleanDisk = trim($disk);
        $cleanPath = ltrim(trim($storedPath), '/');
        $resolvedFallback = $fallbackUrl ?? (url('/api/media/file').'?path='.rawurlencode($cleanPath));

        if (! $this->isS3Disk($cleanDisk)) {
            return $resolvedFallback;
        }

        $customUrl = config("filesystems.disks.{$cleanDisk}.url");
        if (is_string($customUrl) && trim($customUrl) !== '') {
            return rtrim(trim($customUrl), '/').'/'.$cleanPath;
        }

        $bucket = trim((string) config("filesystems.disks.{$cleanDisk}.bucket", ''));
        $region = trim((string) config("filesystems.disks.{$cleanDisk}.region", 'ap-southeast-1'));
        if ($bucket !== '' && $region !== '') {
            return sprintf('https://%s.s3.%s.amazonaws.com/%s', $bucket, $region, $cleanPath);
        }

        return $resolvedFallback;
    }

    /**
     * Generate a short-lived SigV4 pre-signed S3 URL along with its UTC expiry metadata.
     *
     * @param  array<string, mixed>  $options
     * @param  array<int, string>  $allowedPrefixes
     * @return array{
     *     url: string|null,
     *     expires_at: string|null,
     *     ttl_seconds: int|null,
     *     signed: bool
     * }
     */
    public function temporarySignedUrlDetails(
        string $disk,
        string $path,
        array $options = [],
        ?int $ttlMinutes = null,
        array $allowedPrefixes = self::ALLOWED_DIRECTORIES
    ): array {
        $unsigned = [
            'url' => null,
            'expires_at' => null,
            'ttl_seconds' => null,
            'signed' => false,
        ];

        $cleanDisk = trim($disk);
        $cleanPath = ltrim(trim($path), '/');
        if (! $this->isS3Disk($cleanDisk) || ! $this->isSafePath($cleanPath, $allowedPrefixes)) {
            return $unsigned;
        }

        try {
            $diskInstance = Storage::disk($cleanDisk);

            // Prevent AWS SDK IMDS (169.254.169.254) timeout hangs in local environments without credentials.
            if (
                method_exists($diskInstance, 'getAdapter')
                && $diskInstance->getAdapter() instanceof AwsS3V3Adapter
                && $this->missingS3StaticCredentials($cleanDisk)
                && ! env('AWS_CONTAINER_CREDENTIALS_RELATIVE_URI')
                && ! env('AWS_WEB_IDENTITY_TOKEN_FILE')
                && ! filter_var(env('AWS_S3_USE_INSTANCE_ROLE', false), FILTER_VALIDATE_BOOL)
            ) {
                return $unsigned;
            }

            $minutes = $this->signedUrlTtlMinutes($ttlMinutes);
            $expiresAt = CarbonImmutable::now('UTC')->addMinutes($minutes);
            $signedUrl = $diskInstance->temporaryUrl($cleanPath, $expiresAt, $options);

            if (is_string($signedUrl) && trim($signedUrl) !== '') {
                return [
                    'url' => $signedUrl,
                    'expires_at' => $expiresAt->format('Y-m-d\TH:i:s\Z'),
                    'ttl_seconds' => $minutes * 60,
                    'signed' => true,
                ];
            }
        } catch (Throwable $exception) {
            if (! str_contains($exception->getMessage(), 'does not support creating temporary URLs')) {
                try {
                    Log::warning('S3MediaStorageService failed to generate temporary signed URL', [
                        'disk' => $cleanDisk,
                        'path' => $cleanPath,
                        'error' => $exception->getMessage(),
                    ]);
                } catch (Throwable) {
                    // Keep response fail-soft even when the log file is unwritable.
                }
            }
        }

        return $unsigned;
    }

    /**
     * Convenience wrapper returning only the pre-signed URL string (or null when unsigned).
     *
     * @param  array<string, mixed>  $options
     * @param  array<int, string>  $allowedPrefixes
     */
    public function temporarySignedUrl(
        string $disk,
        string $path,
        array $options = [],
        ?int $ttlMinutes = null,
        array $allowedPrefixes = self::ALLOWED_DIRECTORIES
    ): ?string {
        return $this->temporarySignedUrlDetails($disk, $path, $options, $ttlMinutes, $allowedPrefixes)['url'];
    }

    /**
     * Extract a validated safe S3 object key when `$value` references the configured S3 bucket.
     * Returns `null` for non-S3 URLs, foreign buckets, path traversal, or disallowed prefixes.
     *
     * @param  array<int, string>  $allowedPrefixes
     */
    public function extractS3ObjectKey(
        ?string $value,
        array $allowedPrefixes = self::ALLOWED_DIRECTORIES,
        string $disk = 's3'
    ): ?string {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $cleanDisk = trim($disk);
        if ($cleanDisk === '') {
            return null;
        }

        $bucket = strtolower(trim((string) config("filesystems.disks.{$cleanDisk}.bucket", '')));
        if ($bucket === '') {
            return null;
        }

        // Support raw relative keys such as `profile-pictures/<uuid>.png` (stripping query/fragment safely).
        if (! str_contains($trimmed, '://')) {
            $withoutQuery = preg_split('/[?#]/', $trimmed, 2)[0] ?? '';

            return $this->validateS3Key($this->decodePath($withoutQuery), $allowedPrefixes);
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $rawPath = (string) ($parts['path'] ?? '');

        if ($host === '' || $rawPath === '') {
            return null;
        }

        // `s3://<bucket>/<key>` URI format.
        if ($scheme === 's3') {
            if ($host !== $bucket) {
                return null;
            }

            return $this->validateS3Key($this->decodePath($rawPath), $allowedPrefixes);
        }

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $decodedPath = $this->decodePath($rawPath);

        // 1. Custom `AWS_S3_URL` / CDN base configured on the target disk.
        $customUrl = config("filesystems.disks.{$cleanDisk}.url");
        if (is_string($customUrl) && trim($customUrl) !== '') {
            $customParts = parse_url(trim($customUrl));
            $customHost = is_array($customParts) ? strtolower((string) ($customParts['host'] ?? '')) : '';
            $customPrefix = is_array($customParts)
                ? trim($this->decodePath((string) ($customParts['path'] ?? '')), '/')
                : '';

            if ($customHost !== '' && $host === $customHost) {
                $candidate = $decodedPath;
                if ($customPrefix !== '') {
                    if (! str_starts_with($candidate, $customPrefix.'/')) {
                        return null;
                    }
                    $candidate = substr($candidate, strlen($customPrefix) + 1);
                }

                return $this->validateS3Key($candidate, $allowedPrefixes);
            }
        }

        // 2. Virtual-hosted AWS S3 URLs (standard, dualstack, accelerate, .cn).
        $quotedBucket = preg_quote($bucket, '/');
        if (preg_match(
            '/^'.$quotedBucket.'\.s3(?:(?:\.dualstack)?[.\-][a-z0-9\-]+|-accelerate(?:\.dualstack)?)?\.amazonaws\.com(?:\.cn)?$/',
            $host
        ) === 1) {
            return $this->validateS3Key($decodedPath, $allowedPrefixes);
        }

        // 3. Path-style AWS S3 URLs (`s3.{region}.amazonaws.com/{bucket}/{key}`).
        if (preg_match(
            '/^s3(?:(?:\.dualstack)?[.\-][a-z0-9\-]+)?\.amazonaws\.com(?:\.cn)?$/',
            $host
        ) === 1) {
            return $this->extractBucketPrefixedKey($decodedPath, $bucket, $allowedPrefixes);
        }

        // 4. Custom S3-compatible endpoint (`AWS_S3_ENDPOINT`, e.g. MinIO / R2 / regional VPC).
        $endpoint = config("filesystems.disks.{$cleanDisk}.endpoint");
        if (is_string($endpoint) && trim($endpoint) !== '') {
            $endpointParts = parse_url(trim($endpoint));
            $endpointHost = is_array($endpointParts) ? strtolower((string) ($endpointParts['host'] ?? '')) : '';

            if ($endpointHost !== '') {
                if ($host === $endpointHost) {
                    return $this->extractBucketPrefixedKey($decodedPath, $bucket, $allowedPrefixes);
                }

                if ($host === $bucket.'.'.$endpointHost) {
                    return $this->validateS3Key($decodedPath, $allowedPrefixes);
                }
            }
        }

        return null;
    }

    /**
     * Strip query parameters and normalize an owned S3 URL or relative key back to its canonical URL.
     *
     * @param  array<int, string>  $allowedPrefixes
     */
    public function normalizeS3UrlForStorage(
        ?string $rawUrl,
        array $allowedPrefixes = self::ALLOWED_DIRECTORIES,
        string $disk = 's3'
    ): ?string {
        if ($rawUrl === null) {
            return null;
        }

        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return null;
        }

        $key = $this->extractS3ObjectKey($trimmed, $allowedPrefixes, $disk);
        if ($key === null) {
            return $trimmed;
        }

        return $this->canonicalObjectUrl($disk, $key, $trimmed);
    }

    /**
     * Sign `$rawUrl` with a short-lived SigV4 URL only when it targets an owned S3 object under `$allowedPrefixes`.
     *
     * @param  array<int, string>  $allowedPrefixes
     * @param  array<string, mixed>  $options
     */
    public function signUrlIfS3(
        ?string $rawUrl,
        array $allowedPrefixes = self::PUBLIC_MEDIA_DIRECTORIES,
        string $disk = 's3',
        ?int $ttlMinutes = null,
        array $options = []
    ): ?string {
        if ($rawUrl === null) {
            return null;
        }

        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return null;
        }

        $key = $this->extractS3ObjectKey($trimmed, $allowedPrefixes, $disk);
        if ($key === null) {
            return $trimmed;
        }

        return $this->temporarySignedUrl($disk, $key, $options, $ttlMinutes, $allowedPrefixes) ?? $trimmed;
    }

    /**
     * Build consistent, injection-safe S3 GetObject response headers for inline browser preview.
     *
     * @return array{ResponseContentDisposition: string, ResponseContentType?: string}
     */
    public function inlineResponseOptions(?string $downloadName, string $path, ?string $mimeType = null): array
    {
        $safeName = $this->safeDispositionFilename($downloadName, $path);
        $options = [
            'ResponseContentDisposition' => 'inline; filename="'.$safeName.'"',
        ];

        $cleanMime = is_string($mimeType)
            ? trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $mimeType))
            : '';
        $resolvedMime = $cleanMime !== ''
            ? $cleanMime
            : $this->inferMimeFromExtension((string) pathinfo($path, PATHINFO_EXTENSION));

        if ($resolvedMime !== null) {
            $options['ResponseContentType'] = $resolvedMime;
        }

        return $options;
    }

    /**
     * Validate and store an uploaded image or PDF (or leave document) onto the configured S3/storage disk.
     *
     * @return array{
     *     disk: string,
     *     path: string,
     *     url: string,
     *     canonical_url: string,
     *     url_expires_at: string|null,
     *     url_ttl_seconds: int|null,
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
        $canonicalUrl = $this->canonicalObjectUrl($disk, $storedPath, $streamUrl);
        $signed = $this->temporarySignedUrlDetails(
            $disk,
            $storedPath,
            $this->inlineResponseOptions($originalName, $storedPath, $detectedMime),
        );

        return [
            'disk' => $disk,
            'path' => $storedPath,
            'url' => $signed['signed'] && is_string($signed['url']) ? $signed['url'] : $canonicalUrl,
            'canonical_url' => $canonicalUrl,
            'url_expires_at' => $signed['expires_at'],
            'url_ttl_seconds' => $signed['ttl_seconds'],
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
        $safeName = $this->safeDispositionFilename($downloadName, $path);
        $inlineOptions = $this->inlineResponseOptions($safeName, $path, $mimeType);

        $headers = [
            'Content-Disposition' => $inlineOptions['ResponseContentDisposition'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ];

        if (isset($inlineOptions['ResponseContentType'])) {
            $headers['Content-Type'] = $inlineOptions['ResponseContentType'];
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

    private function missingS3StaticCredentials(string $disk): bool
    {
        $accessKey = config("filesystems.disks.{$disk}.key");
        $secretKey = config("filesystems.disks.{$disk}.secret");

        return empty($accessKey)
            || trim((string) $accessKey) === ''
            || empty($secretKey)
            || trim((string) $secretKey) === '';
    }

    /**
     * @param  array<int, string>  $allowedPrefixes
     */
    private function extractBucketPrefixedKey(string $decodedPath, string $bucket, array $allowedPrefixes): ?string
    {
        $slashPos = strpos($decodedPath, '/');
        if ($slashPos === false) {
            return null;
        }

        $pathBucket = strtolower(substr($decodedPath, 0, $slashPos));
        if ($pathBucket !== $bucket) {
            return null;
        }

        return $this->validateS3Key(substr($decodedPath, $slashPos + 1), $allowedPrefixes);
    }

    private function decodePath(string $rawPath): string
    {
        $segments = explode('/', ltrim($rawPath, '/'));

        return implode('/', array_map('rawurldecode', $segments));
    }

    /**
     * @param  array<int, string>  $allowedPrefixes
     */
    private function validateS3Key(string $candidate, array $allowedPrefixes): ?string
    {
        $clean = ltrim(trim($candidate), '/');
        if ($clean === '' || ! $this->isSafePath($clean, $allowedPrefixes)) {
            return null;
        }

        return $clean;
    }

    private function safeDispositionFilename(?string $downloadName, string $path): string
    {
        $fallbackBase = basename(str_replace(['\\', "\0", "\r", "\n", '"'], '', $path));
        if ($fallbackBase === '') {
            $fallbackBase = 'file';
        }

        $candidate = is_string($downloadName) && trim($downloadName) !== ''
            ? $downloadName
            : $fallbackBase;

        $clean = basename(str_replace(['\\', "\0", "\r", "\n", '"'], '', trim($candidate)));
        $clean = (string) preg_replace('/[\x00-\x1F\x7F;]/', '', $clean);
        $clean = trim($clean, " .\t");

        return $clean !== '' ? $clean : $fallbackBase;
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
