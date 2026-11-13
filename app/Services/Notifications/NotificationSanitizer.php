<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Secure Coding (XSS & Email Header Injection Prevention)
 * Description: Sanitizes notification subjects, email headers, and text payloads before
 *              persistence and AWS SES transmission.
 */

namespace App\Services\Notifications;

class NotificationSanitizer
{
    public function sanitizeHeader(string $value, int $maxLength = 255): string
    {
        // Prevent SMTP/SES email header injection by removing CR, LF, and control characters.
        $cleaned = preg_replace('/[\r\n\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $trimmed = trim($cleaned);

        return mb_substr($trimmed, 0, $maxLength);
    }

    public function sanitizeBody(string $value, int $maxLength = 5000): string
    {
        $withoutControl = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $trimmed = trim(strip_tags($withoutControl));

        return mb_substr($trimmed, 0, $maxLength);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, scalar|null>
     */
    public function sanitizeMetadata(array $metadata): array
    {
        $sanitized = [];

        foreach ($metadata as $key => $val) {
            $safeKey = preg_replace('/[^a-zA-Z0-9_.-]/', '_', (string) $key) ?? 'key';
            if (is_scalar($val) || $val === null) {
                $sanitized[$safeKey] = is_string($val) ? $this->sanitizeBody($val, 500) : $val;
            }
        }

        return $sanitized;
    }
}
