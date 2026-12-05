<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Inter-module Web Service consumer dispatching notifications to Module 5 via
 *              REST API (POST /api/notifications/dispatch) with automatic local service fallback.
 */

namespace App\Services\Integration;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditVerification;
use App\Models\Log as AuditLog;
use App\Models\NotificationRecord;
use App\Models\User;
use App\Services\Notifications\NotificationDispatchService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log as SystemLog;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class NotificationServiceClient
{
    public function __construct(
        private readonly NotificationDispatchService $localDispatchService
    ) {
    }

    /**
     * Dispatch a notification to Module 5 over HTTP when enabled, or fall back seamlessly
     * to NotificationDispatchService::dispatchToUser() for single-server and test execution.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function dispatchNotification(
        int $recipientUserId,
        string $eventType,
        string $subject,
        string $message,
        array $metadata = [],
        ?int $studentId = null,
        ?string $requestId = null,
        string $channel = 'both'
    ): array {
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();
        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');

        $resolvedChannel = in_array($channel, NotificationRecord::CHANNELS, true)
            ? $channel
            : NotificationRecord::CHANNEL_BOTH;

        // Module 5's database schema restricts event_type to NotificationRecord::EVENT_TYPES.
        // Preserve custom domain event names inside metadata while mapping transport safely.
        $transportEventType = in_array($eventType, NotificationRecord::EVENT_TYPES, true)
            ? $eventType
            : NotificationRecord::EVENT_LOGIN_ALERT;

        $enrichedMetadata = array_merge($metadata, [
            'domain_event_type' => $eventType,
            'request_id' => $resolvedRequestId,
            'dispatched_at' => $timestamp,
        ]);

        if ((bool) config('audit_user.integration.notification_http_enabled', false)) {
            $httpResult = $this->dispatchOverHttp(
                recipientUserId: $recipientUserId,
                eventType: $transportEventType,
                channel: $resolvedChannel,
                subject: $subject,
                message: $message,
                metadata: $enrichedMetadata,
                studentId: $studentId,
                requestId: $resolvedRequestId,
                timestamp: $timestamp,
            );

            if ($httpResult['dispatched'] === true) {
                return $httpResult;
            }

            // Fall back cleanly to local dispatch if remote HTTP transport failed.
            $fallback = $this->dispatchLocally(
                recipientUserId: $recipientUserId,
                eventType: $transportEventType,
                channel: $resolvedChannel,
                subject: $subject,
                message: $message,
                metadata: $enrichedMetadata,
                studentId: $studentId,
                requestId: $resolvedRequestId,
            );

            if ($fallback['dispatched'] === true) {
                $fallback['transport'] = 'local_fallback';
                $fallback['http_error'] = $httpResult['error'] ?? null;

                return $fallback;
            }

            return $httpResult;
        }

        return $this->dispatchLocally(
            recipientUserId: $recipientUserId,
            eventType: $transportEventType,
            channel: $resolvedChannel,
            subject: $subject,
            message: $message,
            metadata: $enrichedMetadata,
            studentId: $studentId,
            requestId: $resolvedRequestId,
        );
    }

    /**
     * Alert all active Admin users whenever audit log integrity verification detects tampering.
     */
    public function notifyAdminsOfTampering(
        AuditLog $log,
        AuditVerification $verification,
        ?string $requestId = null
    ): int {
        $admins = User::query()
            ->where('role', UserRole::Admin->value)
            ->where('status', UserStatus::Active->value)
            ->get();

        $notifiedCount = 0;
        $subject = sprintf('Security Alert: Audit Log #%d Tampering Detected', (int) $log->id);
        $message = sprintf(
            'Integrity verification (#%d) detected tampering on audit log #%d (module: %s, event: %s). Reason: %s',
            (int) $verification->id,
            (int) $log->id,
            (string) ($log->module ?? 'system'),
            (string) ($log->event_type ?? 'general'),
            (string) ($verification->discrepancy_reason ?? 'Cryptographic digest mismatch.')
        );

        $metadata = [
            'log_id' => (int) $log->id,
            'verification_id' => (int) $verification->id,
            'module' => $log->module,
            'event_type' => $log->event_type,
            'computed_hash' => $verification->computed_hash,
            'blockchain_hash' => $verification->blockchain_hash,
            'previous_hash_valid' => $verification->previous_hash_valid,
            'blockchain_match' => $verification->blockchain_match,
            'discrepancy_reason' => $verification->discrepancy_reason,
            'severity' => 'critical',
        ];

        foreach ($admins as $admin) {
            $result = $this->dispatchNotification(
                recipientUserId: (int) $admin->id,
                eventType: 'audit_tampering_detected',
                subject: $subject,
                message: $message,
                metadata: $metadata,
                studentId: null,
                requestId: $requestId,
                channel: NotificationRecord::CHANNEL_BOTH,
            );

            if (($result['dispatched'] ?? false) === true) {
                $notifiedCount++;
            }
        }

        return $notifiedCount;
    }

    /**
     * Send ONE consolidated security alert per active Admin user when full-chain auditing
     * detects tampered logs or blockchain ledger integrity failures (preventing alert storms).
     *
     * @param  array<int, int>  $tamperedLogIds
     * @param  array<string, mixed>  $ledgerIntegrity
     */
    public function notifyAdminsOfChainAuditFailure(
        array $tamperedLogIds,
        array $ledgerIntegrity,
        int $totalChecked,
        ?string $requestId = null
    ): int {
        $admins = User::query()
            ->where('role', UserRole::Admin->value)
            ->where('status', UserStatus::Active->value)
            ->get();

        $normalizedIds = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            $tamperedLogIds
        )));
        $tamperedCount = count($normalizedIds);
        $displayedIds = array_slice($normalizedIds, 0, 25);
        $remainingCount = max(0, $tamperedCount - count($displayedIds));

        $idsText = $displayedIds !== []
            ? '#'.implode(', #', $displayedIds).($remainingCount > 0 ? sprintf(' (+%d more)', $remainingCount) : '')
            : 'none';

        $ledgerValid = (bool) ($ledgerIntegrity['valid'] ?? false);
        $ledgerProvider = (string) ($ledgerIntegrity['provider'] ?? 'unknown');
        $ledgerErrors = is_array($ledgerIntegrity['errors'] ?? null)
            ? array_values(array_map('strval', $ledgerIntegrity['errors']))
            : [];

        $subject = $tamperedCount > 0
            ? sprintf(
                'Security Alert: Audit Chain Integrity Violation (%d Tampered Log%s)',
                $tamperedCount,
                $tamperedCount === 1 ? '' : 's'
            )
            : 'Security Alert: Blockchain Ledger Integrity Violation Detected';

        $ledgerStatusText = $ledgerValid
            ? sprintf('Ledger (%s) integrity check passed.', $ledgerProvider)
            : sprintf(
                'Ledger (%s) integrity check failed%s.',
                $ledgerProvider,
                $ledgerErrors !== []
                    ? ': '.mb_substr(implode('; ', array_slice($ledgerErrors, 0, 5)), 0, 500)
                    : ''
            );

        $message = sprintf(
            'Full audit chain verification checked %d log(s) and detected %d tampered log(s) (IDs: %s). %s',
            $totalChecked,
            $tamperedCount,
            $idsText,
            $ledgerStatusText
        );

        $metadata = [
            'domain_event_type' => 'audit_chain_integrity_violation',
            'total_logs_checked' => $totalChecked,
            'tampered_logs_count' => $tamperedCount,
            'tampered_log_ids' => array_slice($normalizedIds, 0, 100),
            'tampered_log_ids_truncated' => $tamperedCount > 100,
            'ledger_valid' => $ledgerValid,
            'ledger_provider' => $ledgerProvider,
            'ledger_errors' => array_slice($ledgerErrors, 0, 10),
            'severity' => 'critical',
        ];

        $notifiedCount = 0;

        foreach ($admins as $admin) {
            $result = $this->dispatchNotification(
                recipientUserId: (int) $admin->id,
                eventType: 'audit_chain_integrity_violation',
                subject: $subject,
                message: $message,
                metadata: $metadata,
                studentId: null,
                requestId: $requestId,
                channel: NotificationRecord::CHANNEL_BOTH,
            );

            if (($result['dispatched'] ?? false) === true) {
                $notifiedCount++;
            }
        }

        return $notifiedCount;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function dispatchOverHttp(
        int $recipientUserId,
        string $eventType,
        string $channel,
        string $subject,
        string $message,
        array $metadata,
        ?int $studentId,
        string $requestId,
        string $timestamp
    ): array {
        $baseUrl = rtrim((string) config('audit_user.integration.notification_base_url', 'http://127.0.0.1:8000'), '/');
        $url = $baseUrl.'/api/notifications/dispatch';

        try {
            $this->assertSafeNotificationUrl($url);

            $internalToken = (string) config('attendchain.integration.internal_api_token', '');
            $timeout = max(1, (int) config('attendchain.integration.http_timeout_seconds', 5));

            $payload = array_filter([
                'recipient_user_id' => $recipientUserId,
                'event_type' => $eventType,
                'channel' => $channel,
                'subject' => mb_substr($subject, 0, 255),
                'message' => mb_substr($message, 0, 5000),
                'student_id' => $studentId,
                'metadata' => $metadata,
                'request_id' => $requestId,
                'timestamp' => $timestamp,
            ], static fn (mixed $value): bool => $value !== null);

            $client = Http::acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->withHeaders([
                    'X-Request-Id' => $requestId,
                ]);

            if ($internalToken !== '') {
                $client = $client->withToken($internalToken);
            }

            $response = $client->post($url, $payload);

            if ($response->successful()) {
                $json = $response->json();

                return [
                    'dispatched' => true,
                    'transport' => 'http',
                    'status' => $response->status(),
                    'request_id' => $requestId,
                    'response' => is_array($json) ? $json : null,
                ];
            }

            SystemLog::warning('NotificationServiceClient HTTP dispatch returned non-2xx', [
                'url' => $url,
                'status' => $response->status(),
                'request_id' => $requestId,
            ]);

            return [
                'dispatched' => false,
                'transport' => 'http',
                'status' => $response->status(),
                'request_id' => $requestId,
                'error' => sprintf('Module 5 notification API returned HTTP %d.', $response->status()),
            ];
        } catch (Throwable $exception) {
            SystemLog::warning('NotificationServiceClient HTTP dispatch failed', [
                'url' => $url,
                'request_id' => $requestId,
                'error' => $exception->getMessage(),
            ]);

            return [
                'dispatched' => false,
                'transport' => 'http',
                'request_id' => $requestId,
                'error' => $exception->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function dispatchLocally(
        int $recipientUserId,
        string $eventType,
        string $channel,
        string $subject,
        string $message,
        array $metadata,
        ?int $studentId,
        string $requestId
    ): array {
        $recipient = User::query()->find($recipientUserId);
        if ($recipient === null) {
            return [
                'dispatched' => false,
                'transport' => 'local',
                'request_id' => $requestId,
                'error' => 'Notification recipient user was not found.',
            ];
        }

        try {
            $record = $this->localDispatchService->dispatchToUser(
                recipient: $recipient,
                eventType: $eventType,
                subject: mb_substr($subject, 0, 255),
                message: mb_substr($message, 0, 5000),
                channel: $channel,
                studentId: $studentId,
                metadata: $metadata,
            );

            return [
                'dispatched' => true,
                'transport' => 'local',
                'request_id' => $requestId,
                'notification_id' => $record->id,
                'status' => $record->status,
            ];
        } catch (Throwable $exception) {
            SystemLog::warning('NotificationServiceClient local dispatch failed', [
                'recipient_user_id' => $recipientUserId,
                'request_id' => $requestId,
                'error' => $exception->getMessage(),
            ]);

            return [
                'dispatched' => false,
                'transport' => 'local',
                'request_id' => $requestId,
                'error' => $exception->getMessage(),
            ];
        }
    }

    /**
     * Validate notification endpoint URL against allowed schemes, credential rules, and SSRF host allowlist.
     */
    public function assertSafeNotificationUrl(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new RuntimeException('Malformed notification service URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Notification endpoint scheme is not permitted.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Credentials in notification endpoint URL are not permitted.');
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            (array) config('audit_user.integration.allowed_hosts', ['127.0.0.1', 'localhost'])
        ), static fn (string $item): bool => $item !== ''));

        if ($host === '' || ! in_array($host, $allowedHosts, true)) {
            throw new RuntimeException(
                sprintf('Notification endpoint host "%s" is blocked by SSRF allowlist.', $host)
            );
        }
    }
}
