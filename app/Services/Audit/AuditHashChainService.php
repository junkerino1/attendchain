<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Cryptographic SHA-256 canonical JSON hash-chaining, constant-time integrity
 *              verification, and optional HMAC-SHA256 replay-protected request validation.
 */

namespace App\Services\Audit;

use App\Models\Log;
use Illuminate\Support\Carbon;
use Throwable;

class AuditHashChainService
{
    public const GENESIS_PREVIOUS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Recursively canonicalize associative arrays via key sorting while preserving list order.
     */
    public function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    /**
     * Encode an array payload into deterministic canonical JSON.
     *
     * @param  array<mixed>  $payload
     */
    public function canonicalJson(array $payload): string
    {
        $canonical = $this->canonicalize($payload);

        return json_encode(
            $canonical,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        ) ?: '{}';
    }

    /**
     * Compute the canonical SHA-256 audit hash linking record fields to the prior hash.
     *
     * @param  array<mixed>  $payload
     */
    public function computePayloadHash(
        int $userId,
        string $module,
        string $eventType,
        string $action,
        array $payload,
        string $timestampUtc,
        string $previousHash
    ): string {
        $normalizedTimestamp = $this->normalizeTimestampUtc($timestampUtc);
        $canonicalPayload = $this->canonicalJson($payload);

        $canonicalMaterial = implode('|', [
            'attendchain_audit_v1',
            (string) $userId,
            $module,
            $eventType,
            $action,
            $canonicalPayload,
            $normalizedTimestamp,
            $previousHash,
        ]);

        return hash('sha256', $canonicalMaterial);
    }

    /**
     * Recompute the canonical SHA-256 hash directly from a persisted Log Eloquent model.
     */
    public function computeHashForLog(Log $log): string
    {
        $payload = is_array($log->action_payload) ? $log->action_payload : [];
        $timestampUtc = $log->timestamp !== null
            ? $log->timestamp->utc()->format('Y-m-d\TH:i:s\Z')
            : '';

        return $this->computePayloadHash(
            userId: (int) $log->user_id,
            module: (string) ($log->module ?? 'system'),
            eventType: (string) ($log->event_type ?? 'general'),
            action: (string) ($log->action ?? ''),
            payload: $payload,
            timestampUtc: $timestampUtc,
            previousHash: (string) ($log->previous_hash ?: self::GENESIS_PREVIOUS_HASH),
        );
    }

    /**
     * Compare two hex digest strings in constant time to prevent timing side channels.
     */
    public function hashesEqual(?string $expected, ?string $actual): bool
    {
        if ($expected === null || $actual === null || $expected === '' || $actual === '') {
            return false;
        }

        return hash_equals($expected, $actual);
    }

    /**
     * Fetch the latest chained payload_hash from the logs table or genesis hash if empty.
     * When executed inside an active DB transaction, pass $lockForUpdate = true to serialize
     * concurrent chain appends and prevent hash-chain forks.
     */
    public function latestPreviousHash(bool $lockForUpdate = false): string
    {
        $query = Log::query()
            ->whereNotNull('payload_hash')
            ->orderByDesc('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $latest = $query->value('payload_hash');

        return is_string($latest) && $latest !== ''
            ? $latest
            : self::GENESIS_PREVIOUS_HASH;
    }

    /**
     * Resolve the expected previous_hash for a given Log by inspecting its preceding record.
     */
    public function resolveExpectedPreviousHash(Log $log): string
    {
        $precedingHash = Log::query()
            ->where('id', '<', $log->id)
            ->whereNotNull('payload_hash')
            ->orderByDesc('id')
            ->value('payload_hash');

        return is_string($precedingHash) && $precedingHash !== ''
            ? $precedingHash
            : self::GENESIS_PREVIOUS_HASH;
    }

    /**
     * Determine whether an HMAC secret is configured for inter-module replay protection.
     */
    public function isHmacConfigured(): bool
    {
        return trim((string) config('audit_user.security.hmac_secret', '')) !== '';
    }

    /**
     * Compute an HMAC-SHA256 signature for a timestamp and raw request payload.
     */
    public function signPayload(string $timestamp, string $rawPayload): string
    {
        $secret = (string) config('audit_user.security.hmac_secret', '');

        return hash_hmac('sha256', $timestamp.'.'.$rawPayload, $secret);
    }

    /**
     * Verify an optional replay-protected HMAC-SHA256 signature when hmac_secret is configured.
     */
    public function verifyHmacSignature(?string $signature, ?string $timestamp, string $rawPayload): bool
    {
        $secret = trim((string) config('audit_user.security.hmac_secret', ''));
        if ($secret === '') {
            return true;
        }

        if ($signature === null || trim($signature) === '' || $timestamp === null || trim($timestamp) === '') {
            return false;
        }

        $parsedEpoch = $this->parseReplayTimestamp($timestamp);
        if ($parsedEpoch === null) {
            return false;
        }

        $windowSeconds = max(1, (int) config('audit_user.security.replay_window_seconds', 300));
        $drift = abs(now()->utc()->timestamp - $parsedEpoch);
        if ($drift > $windowSeconds) {
            return false;
        }

        $normalizedSignature = strtolower(trim($signature));
        if (str_starts_with($normalizedSignature, 'sha256=')) {
            $normalizedSignature = substr($normalizedSignature, 7);
        }

        $expected = hash_hmac('sha256', trim($timestamp).'.'.$rawPayload, $secret);

        return hash_equals($expected, $normalizedSignature);
    }

    private function normalizeTimestampUtc(string $timestampUtc): string
    {
        if (trim($timestampUtc) === '') {
            return '';
        }

        try {
            return Carbon::parse($timestampUtc)->utc()->format('Y-m-d\TH:i:s\Z');
        } catch (Throwable) {
            return trim($timestampUtc);
        }
    }

    private function parseReplayTimestamp(string $timestamp): ?int
    {
        $trimmed = trim($timestamp);
        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            return (int) $trimmed;
        }

        try {
            return Carbon::parse($trimmed)->utc()->timestamp;
        } catch (Throwable) {
            return null;
        }
    }
}
