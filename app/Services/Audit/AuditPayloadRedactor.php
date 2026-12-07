<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Security control recursively removing sensitive credential keys, masking emails,
 *              stripping control characters, neutralizing prompt-injection directives, and
 *              bounding payload depth/size before audit persistence or AI summarization.
 */

namespace App\Services\Audit;

class AuditPayloadRedactor
{
    private const MAX_KEYS_PER_LEVEL = 50;
    private const MAX_STRING_LENGTH = 500;

    /** @var list<string> */
    private const SENSITIVE_KEY_TOKENS = [
        'password',
        'passwd',
        'pwd',
        'token',
        'qr_token',
        'qr_payload',
        'secret',
        'authorization',
        'api_token_hash',
        'google_sub',
        'credential',
        'private_key',
        'remember_token',
        'cookie',
        'otp',
        'totp',
        'pin_code',
        'verification_code',
        'invite_code',
        'plain_code',
        'raw_code',
        'ssn',
    ];

    /** @var list<string> */
    private const EXACT_OR_SEGMENT_SENSITIVE_TOKENS = [
        'pin',
    ];

    /** @var list<string> */
    private const PROMPT_INJECTION_PATTERNS = [
        '/ignore\s+(all\s+|any\s+)?(previous|prior|above|earlier)\s+(instructions?|prompts?|rules?|directives?)/i',
        '/disregard\s+(all\s+|any\s+)?(previous|prior|above|earlier)\s+(instructions?|prompts?|rules?|directives?)/i',
        '/override\s+(system|developer|safety)\s+(instructions?|prompts?|rules?)/i',
        '/forget\s+(all\s+|everything\s+)?(above|previous|prior)/i',
        '/you\s+are\s+now\s+(a|an|in)\s+/i',
        '/\b(system|assistant|developer)\s*:/i',
        '/<\|[^|]{1,64}\|>/',
        '/```\s*(system|prompt|instructions?)/i',
        '/<<<\s*(AUDIT_EVENT_JSON|AUDIT_CONTEXT_JSON|FORENSICS_CONTEXT_JSON|USER_QUESTION)|(AUDIT_EVENT_JSON|AUDIT_CONTEXT_JSON|FORENSICS_CONTEXT_JSON|USER_QUESTION)\s*>>>/i',
    ];

    /**
     * Recursively redact sensitive fields, neutralize prompt injection, and cap depth/size.
     *
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public function redactPayload(array $payload, int $maxDepth = 5, int $maxBytes = 16384): array
    {
        $sanitized = $this->walkArray($payload, 0, max(1, $maxDepth));
        $encoded = json_encode($sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($encoded !== false && strlen($encoded) > $maxBytes) {
            return $this->truncateToByteBudget($sanitized, $maxBytes, strlen($encoded));
        }

        return $sanitized;
    }

    /**
     * Sanitize a free-text string (strip control/CRLF chars, neutralize prompt injection, mask emails).
     */
    public function sanitizeText(string $text, int $maxLength = self::MAX_STRING_LENGTH, bool $maskEmails = true): string
    {
        // Replace CR/LF/tabs with spaces to prevent log forging (CWE-117).
        $cleaned = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $text);
        // Strip remaining ASCII control characters.
        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/', '', $cleaned) ?? $cleaned;
        // Collapse repeated whitespace.
        $cleaned = preg_replace('/\s{2,}/', ' ', trim($cleaned)) ?? trim($cleaned);

        if ($maskEmails) {
            $cleaned = $this->maskEmailsInText($cleaned);
        }

        $cleaned = $this->neutralizePromptInjection($cleaned);

        if ($maxLength > 0 && mb_strlen($cleaned) > $maxLength) {
            $cleaned = mb_substr($cleaned, 0, max(1, $maxLength - 3)).'...';
        }

        return $cleaned;
    }

    /**
     * Sanitize a natural-language AI prompt/question while preserving legitimate semantic text.
     */
    public function sanitizeFreeText(string $input, int $maxLength = 500): string
    {
        return $this->sanitizeText($input, $maxLength, true);
    }

    /**
     * Determine whether an array key refers to sensitive credential/secret material.
     */
    public function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(trim($key));
        if ($normalized === '') {
            return false;
        }

        foreach (self::SENSITIVE_KEY_TOKENS as $sensitiveToken) {
            if ($normalized === $sensitiveToken || str_contains($normalized, $sensitiveToken)) {
                return true;
            }
        }

        foreach (self::EXACT_OR_SEGMENT_SENSITIVE_TOKENS as $exactToken) {
            if (
                $normalized === $exactToken
                || preg_match('/(^|[_\-.])'.preg_quote($exactToken, '/').'([_\-.]|$)/', $normalized) === 1
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mask email addresses found inside free-text strings (e.g. alice@tarc.edu.my -> a***@tarc.edu.my).
     */
    public function maskEmailsInText(string $text): string
    {
        return preg_replace_callback(
            '/\b([a-zA-Z0-9._%+-]+)@([a-zA-Z0-9.-]+\.[a-zA-Z]{2,})\b/',
            static function (array $matches): string {
                $local = $matches[1];
                $domain = $matches[2];
                $prefix = mb_strlen($local) > 1 ? mb_substr($local, 0, 1) : '';

                return $prefix.'***@'.$domain;
            },
            $text
        ) ?? $text;
    }

    /**
     * Neutralize common LLM prompt-injection directives and delimiter breakout tokens.
     */
    public function neutralizePromptInjection(string $text): string
    {
        $result = $text;

        foreach (self::PROMPT_INJECTION_PATTERNS as $pattern) {
            $result = preg_replace($pattern, '[FILTERED_DIRECTIVE]', $result) ?? $result;
        }

        return $result;
    }

    /**
     * @param  array<mixed>  $items
     * @return array<mixed>
     */
    private function walkArray(array $items, int $depth, int $maxDepth): array
    {
        if ($depth >= $maxDepth) {
            return ['_truncated_depth' => true];
        }

        $isList = array_is_list($items);
        $result = [];
        $processed = 0;

        foreach ($items as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                // Completely remove sensitive keys so secrets never reach storage or AI prompts.
                continue;
            }

            if ($processed >= self::MAX_KEYS_PER_LEVEL) {
                if (! $isList) {
                    $result['_truncated_keys'] = count($items) - $processed;
                }
                break;
            }

            $processed++;
            $sanitizedKey = is_string($key)
                ? $this->sanitizeText($key, 100, false)
                : $key;

            $sanitizedValue = $this->sanitizeValue($value, $depth + 1, $maxDepth);

            if ($isList) {
                $result[] = $sanitizedValue;
            } else {
                $result[$sanitizedKey] = $sanitizedValue;
            }
        }

        return $result;
    }

    private function sanitizeValue(mixed $value, int $depth, int $maxDepth): mixed
    {
        if (is_array($value)) {
            return $this->walkArray($value, $depth, $maxDepth);
        }

        if (is_string($value)) {
            return $this->sanitizeText($value, self::MAX_STRING_LENGTH, true);
        }

        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            return $value;
        }

        if ($value instanceof \Stringable) {
            return $this->sanitizeText((string) $value, self::MAX_STRING_LENGTH, true);
        }

        return '[UNSERIALIZABLE_VALUE]';
    }

    /**
     * Bound serialized payload size safely without producing invalid JSON.
     *
     * @param  array<mixed>  $sanitized
     * @return array<string, mixed>
     */
    private function truncateToByteBudget(array $sanitized, int $maxBytes, int $originalSize): array
    {
        $trimmed = [];
        $budget = max(256, $maxBytes - 128);
        $used = 2;

        foreach ($sanitized as $key => $value) {
            $fragment = json_encode([$key => $value], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($fragment === false) {
                continue;
            }

            if ($used + strlen($fragment) > $budget) {
                break;
            }

            $trimmed[(string) $key] = $value;
            $used += strlen($fragment);
        }

        $trimmed['_truncated'] = true;
        $trimmed['_original_bytes'] = $originalSize;

        return $trimmed;
    }
}
