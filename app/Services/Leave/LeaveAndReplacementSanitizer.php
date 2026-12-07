<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Secure Coding)
 * Description: Sanitizes student leave reasons, admin review remarks, and supporting document
 *              filenames/references against Stored XSS, CR/LF injection, control characters,
 *              and directory path traversal attacks.
 */

namespace App\Services\Leave;

class LeaveAndReplacementSanitizer
{
    private const ALLOWED_EXTENSIONS = [
        'pdf',
        'jpg',
        'jpeg',
        'png',
        'webp',
        'gif',
        'doc',
        'docx',
    ];

    /**
     * Strip HTML/script tags and control characters from free-text reasons and review remarks.
     */
    public function sanitizeText(?string $value, int $maxLength = 2000): string
    {
        if ($value === null) {
            return '';
        }

        // Remove <script>...</script> blocks including content before stripping remaining tags
        $withoutScripts = (string) preg_replace('#<script\b[^>]*>(.*?)</script>#is', '', $value);
        $stripped = strip_tags($withoutScripts);
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', $stripped);
        $normalized = str_replace(["\r\n", "\r"], "\n", $clean);

        return mb_substr(trim($normalized), 0, $maxLength);
    }

    /**
     * Sanitize attachment filename against path traversal (../, \, /, null bytes)
     * and enforce safe document extension whitelist.
     */
    public function sanitizeAttachmentName(?string $filename): ?string
    {
        if ($filename === null || trim($filename) === '') {
            return null;
        }

        // Neutralize null bytes, directory separators, and traversal sequences
        $normalized = str_replace(["\0", '\\', '/'], '_', trim($filename));
        $normalized = str_replace('..', '_', $normalized);
        $basename = basename($normalized);

        // Keep only safe characters in filename
        $clean = (string) preg_replace('/[^a-zA-Z0-9._\-\s()]/', '', $basename);
        $clean = trim($clean, " .\t\n\r\0\x0B");

        if ($clean === '') {
            return null;
        }

        $extension = strtolower((string) pathinfo($clean, PATHINFO_EXTENSION));
        if ($extension === '' || ! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $clean .= '.pdf';
        }

        return mb_substr($clean, 0, 200);
    }

    /**
     * Sanitize storage reference / document hash / URI key against traversal and control chars.
     */
    public function sanitizeAttachmentReference(?string $reference): ?string
    {
        if ($reference === null || trim($reference) === '') {
            return null;
        }

        $withoutTraversal = str_replace(['..', "\0", "\r", "\n", '\\'], '', trim($reference));
        $stripped = strip_tags($withoutTraversal);
        $clean = (string) preg_replace('/[^a-zA-Z0-9._\-\/:]/', '', $stripped);

        return $clean !== '' ? mb_substr($clean, 0, 250) : null;
    }
}
