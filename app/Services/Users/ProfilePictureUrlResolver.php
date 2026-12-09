<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Detects user profile_picture_url values pointing to the configured private AWS S3
 *              bucket, canonicalizes echoed-back pre-signed URLs before persistence, and generates
 *              time-limited (max 2-hour) AWS SigV4 temporary URLs at API serialization time.
 */

declare(strict_types=1);

namespace App\Services\Users;

use App\Services\Storage\S3MediaStorageService;

class ProfilePictureUrlResolver
{
    public const DEFAULT_SIGNED_TTL_MINUTES = 120; // 2 hours

    public const MAX_SIGNED_TTL_MINUTES = 120; // Hard cap: 2 hours

    public const DEFAULT_SIGNED_URL_TTL_MINUTES = 120; // 2 hours

    public const MAX_SIGNED_URL_TTL_MINUTES = 120; // Hard cap: 2 hours

    /**
     * Restrict pre-signing strictly to avatar/image prefixes so private documents
     * (e.g. `leave-attachments/`, `pdfs/`, `documents/`) can never be signed via `profile_picture_url`.
     *
     * @var array<int, string>
     */
    private const ALLOWED_S3_PREFIXES = [
        'profile-pictures',
        'images',
    ];

    public function __construct(
        private readonly S3MediaStorageService $storage
    ) {
    }

    /**
     * Return the configured pre-signed URL lifetime in minutes (hard-capped at 1..120).
     */
    public function ttlMinutes(): int
    {
        $configured = config('audit_user.media.profile_picture_signed_ttl_minutes');
        $override = ($configured !== null && $configured !== '' && is_numeric($configured))
            ? (int) $configured
            : null;

        $ttl = $override !== null
            ? $this->storage->signedUrlTtlMinutes($override)
            : $this->storage->signedUrlTtlMinutes();

        return max(1, min(self::MAX_SIGNED_TTL_MINUTES, $ttl));
    }

    /**
     * Strip query parameters from our own S3 bucket URLs before saving to MySQL so
     * clients echoing back a 2-hour pre-signed URL never persist expired signatures.
     */
    public function normalizeForStorage(?string $rawUrl): ?string
    {
        if ($rawUrl === null) {
            return null;
        }

        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return null;
        }

        return $this->storage->normalizeS3UrlForStorage(
            $trimmed,
            self::ALLOWED_S3_PREFIXES,
            's3',
        ) ?? $trimmed;
    }

    /**
     * Resolve `profile_picture_url` for API output: if it targets the configured S3 bucket
     * under an allowed image prefix, return a fresh SigV4 pre-signed URL valid for up to 2 hours.
     * External URLs (Google avatars, CDNs, local stream URLs) and private folders are returned unchanged.
     */
    public function resolveForResponse(?string $rawUrl): ?string
    {
        if ($rawUrl === null) {
            return null;
        }

        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return null;
        }

        return $this->storage->signUrlIfS3(
            $trimmed,
            self::ALLOWED_S3_PREFIXES,
            's3',
            $this->ttlMinutes(),
        ) ?? $trimmed;
    }

    /**
     * Extract a validated safe S3 object key when `$value` references the configured S3 bucket.
     * Returns `null` for non-S3 URLs, foreign buckets, path traversal, or disallowed folders.
     */
    public function extractS3ObjectKey(?string $value): ?string
    {
        return $this->storage->extractS3ObjectKey(
            $value,
            self::ALLOWED_S3_PREFIXES,
            's3',
        );
    }
}
