<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Supporting Facade Pattern orchestrating payload redaction, SHA-256 hash chaining,
 *              blockchain anchoring via BlockchainLedgerInterface, AI summarization via
 *              AiLogSummarizerInterface, tamper verification, and admin alerting.
 */

namespace App\Patterns\Facade;

use App\Contracts\Audit\AiLogSummarizerInterface;
use App\Contracts\Audit\BlockchainLedgerInterface;
use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\AuditVerification;
use App\Models\Log;
use App\Models\User;
use App\Services\Audit\AuditHashChainService;
use App\Services\Audit\AuditPayloadRedactor;
use App\Services\Integration\NotificationServiceClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log as SystemLog;
use Illuminate\Support\Str;
use Throwable;

class AuditManagementFacade
{
    public function __construct(
        private readonly BlockchainLedgerInterface $blockchainLedger,
        private readonly AiLogSummarizerInterface $aiSummarizer,
        private readonly AuditPayloadRedactor $redactor,
        private readonly AuditHashChainService $hashChainService,
        private readonly NotificationServiceClient $notificationClient,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    /**
     * Redact, hash-chain, anchor on blockchain, summarize with AI, and persist an audit event.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordAuditEvent(
        User $actor,
        string $module,
        string $eventType,
        string $action,
        array $payload = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $requestId = null,
        bool $anchorOnBlockchain = true,
        bool $generateAiSummary = true
    ): Log {
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();

        // Ensure multi-event internal workflows sharing an HTTP X-Request-Id never collide on the unique column.
        if (Log::query()->where('request_id', $resolvedRequestId)->exists()) {
            $resolvedRequestId = mb_substr($resolvedRequestId, 0, 55).'-'.Str::lower(Str::random(8));
        }

        $cleanModule = $this->redactor->sanitizeText($module, 60, false);
        if ($cleanModule === '') {
            $cleanModule = 'system';
        }

        $cleanEventType = $this->redactor->sanitizeText($eventType, 80, false);
        if ($cleanEventType === '') {
            $cleanEventType = 'general';
        }

        $cleanAction = $this->redactor->sanitizeText($action, 500, true);
        if ($cleanAction === '') {
            $cleanAction = 'Recorded audited system action.';
        }

        $redactedPayload = $this->redactor->redactPayload($payload);
        $actorRole = $this->userAccessGateway->resolveRole($actor);
        $eventTime = now()->utc()->startOfSecond();
        $eventTimeIso = $eventTime->format('Y-m-d\TH:i:s\Z');
        $cleanIp = mb_substr(trim((string) ($ipAddress ?: '127.0.0.1')), 0, 255);
        $cleanUa = mb_substr(
            $this->redactor->sanitizeText((string) ($userAgent ?: 'AttendChain/System'), 1000, false),
            0,
            1000
        );

        /** @var Log $log */
        $log = DB::transaction(function () use (
            $actor,
            $resolvedRequestId,
            $cleanModule,
            $cleanEventType,
            $cleanAction,
            $redactedPayload,
            $actorRole,
            $eventTime,
            $eventTimeIso,
            $cleanIp,
            $cleanUa,
            $anchorOnBlockchain,
            $generateAiSummary
        ): Log {
            $previousHash = $this->hashChainService->latestPreviousHash();
            $payloadHash = $this->hashChainService->computePayloadHash(
                userId: (int) $actor->id,
                module: $cleanModule,
                eventType: $cleanEventType,
                action: $cleanAction,
                payload: $redactedPayload,
                timestampUtc: $eventTimeIso,
                previousHash: $previousHash,
            );

            $blockchainTxHash = null;
            $blockchainBlockIndex = null;
            $blockchainProvider = $this->blockchainLedger->providerName();
            $verificationStatus = Log::VERIFICATION_PENDING;
            $verifiedAt = null;

            if ($anchorOnBlockchain) {
                try {
                    $receipt = $this->blockchainLedger->anchorHash($payloadHash, [
                        'module' => $cleanModule,
                        'event_type' => $cleanEventType,
                        'actor_id' => (int) $actor->id,
                        'actor_role' => $actorRole,
                        'previous_hash' => $previousHash,
                        'request_id' => $resolvedRequestId,
                        'emitted_at' => $eventTimeIso,
                    ]);

                    $blockchainTxHash = $receipt->txHash;
                    $blockchainBlockIndex = $receipt->blockIndex;
                    $blockchainProvider = $receipt->provider;
                    $verificationStatus = $receipt->anchored ? Log::VERIFICATION_VERIFIED : Log::VERIFICATION_PENDING;
                    $verifiedAt = $receipt->anchored ? now()->utc() : null;
                } catch (Throwable $exception) {
                    SystemLog::warning('AuditManagementFacade blockchain anchor failed', [
                        'request_id' => $resolvedRequestId,
                        'provider' => $blockchainProvider,
                        'error' => $exception->getMessage(),
                    ]);
                    $verificationStatus = Log::VERIFICATION_FAILED;
                }
            }

            $summaryMessage = sprintf(
                '[%s | %s] %s',
                $cleanModule,
                $cleanEventType,
                $cleanAction
            );
            $aiProvider = null;
            $aiSummaryStatus = Log::AI_STATUS_PENDING;

            if ($generateAiSummary) {
                $summaryInput = $this->buildSummaryInput(
                    actor: $actor,
                    actorRole: $actorRole,
                    module: $cleanModule,
                    eventType: $cleanEventType,
                    action: $cleanAction,
                    redactedPayload: $redactedPayload,
                    timestampIso: $eventTimeIso,
                    requestId: $resolvedRequestId,
                );

                try {
                    $aiResult = $this->aiSummarizer->summarize(
                        $summaryInput,
                        (string) ($blockchainTxHash ?? $payloadHash)
                    );
                    $summaryMessage = $aiResult->summary;
                    $aiProvider = $aiResult->provider;
                    $aiSummaryStatus = $aiResult->status;
                } catch (Throwable $exception) {
                    SystemLog::warning('AuditManagementFacade AI summary failed', [
                        'request_id' => $resolvedRequestId,
                        'provider' => $this->aiSummarizer->providerName(),
                        'error' => $exception->getMessage(),
                    ]);
                    $aiProvider = $this->aiSummarizer->providerName();
                    $aiSummaryStatus = Log::AI_STATUS_FAILED;
                }
            }

            return Log::query()->create([
                'user_id' => (int) $actor->id,
                'request_id' => $resolvedRequestId,
                'module' => $cleanModule,
                'event_type' => $cleanEventType,
                'actor_role' => $actorRole,
                'action' => $cleanAction,
                'action_payload' => $redactedPayload,
                'summarize_message' => $summaryMessage,
                'ip' => $cleanIp,
                'ua' => $cleanUa,
                'timestamp' => $eventTime,
                'payload_hash' => $payloadHash,
                'previous_hash' => $previousHash,
                'blockchain_tx_hash' => $blockchainTxHash,
                'blockchain_block_index' => $blockchainBlockIndex,
                'blockchain_provider' => $blockchainProvider,
                'verification_status' => $verificationStatus,
                'verified_at' => $verifiedAt,
                'ai_provider' => $aiProvider,
                'ai_summary_status' => $aiSummaryStatus,
            ]);
        });

        return $log->load('user');
    }

    /**
     * Recompute an audit log's hash, validate previous-hash chaining and blockchain anchor,
     * persist an AuditVerification record, and alert Admins if tampering is detected.
     */
    public function verifyLog(
        Log $log,
        ?User $verifier = null,
        ?string $requestId = null
    ): AuditVerification {
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();

        $computedHash = $this->hashChainService->computeHashForLog($log);
        $storedHashMatches = $this->hashChainService->hashesEqual($log->payload_hash, $computedHash);

        $expectedPreviousHash = $this->hashChainService->resolveExpectedPreviousHash($log);
        $previousHashValid = $this->hashChainService->hashesEqual($expectedPreviousHash, $log->previous_hash);

        $blockchainMatch = false;
        $blockchainHash = $log->blockchain_tx_hash;
        $blockchainProvider = $log->blockchain_provider ?: $this->blockchainLedger->providerName();
        $blockchainReason = null;

        if ($log->blockchain_tx_hash === null || trim($log->blockchain_tx_hash) === '') {
            $blockchainReason = 'Audit log does not have an anchored blockchain transaction hash.';
        } else {
            $bcResult = $this->blockchainLedger->verifyHash($log->blockchain_tx_hash, $computedHash);
            $blockchainMatch = $bcResult->matched;
            $blockchainHash = $bcResult->txHash ?: $log->blockchain_tx_hash;
            $blockchainProvider = $bcResult->provider;
            $blockchainReason = $bcResult->reason;
        }

        $discrepancies = [];
        if (! $storedHashMatches) {
            $discrepancies[] = 'Recomputed SHA-256 hash does not match stored payload_hash (database columns modified).';
        }
        if (! $previousHashValid) {
            $discrepancies[] = 'Previous hash chain link does not match preceding audit log record.';
        }
        if (! $blockchainMatch) {
            $discrepancies[] = $blockchainReason ?: 'Blockchain ledger digest does not match recomputed payload hash.';
        }

        $isValid = $storedHashMatches && $previousHashValid && $blockchainMatch;
        $discrepancyReason = $isValid ? null : implode(' ', $discrepancies);
        $verifiedAt = now()->utc();

        $verification = AuditVerification::query()->create([
            'log_id' => (int) $log->id,
            'verified_by_user_id' => $verifier?->id,
            'request_id' => $resolvedRequestId,
            'computed_hash' => $computedHash,
            'blockchain_hash' => $blockchainHash,
            'previous_hash_valid' => $previousHashValid,
            'blockchain_match' => $blockchainMatch,
            'is_valid' => $isValid,
            'discrepancy_reason' => $discrepancyReason,
            'provider' => $blockchainProvider,
            'verified_at' => $verifiedAt,
        ]);

        // Only update verification metadata columns — never mutate hashed audit fields.
        $log->forceFill([
            'verification_status' => $isValid ? Log::VERIFICATION_VERIFIED : Log::VERIFICATION_TAMPERED,
            'verified_at' => $verifiedAt,
        ])->save();

        if (! $isValid) {
            $this->notificationClient->notifyAdminsOfTampering($log, $verification, $resolvedRequestId);
        }

        return $verification->load(['log', 'verifiedBy']);
    }

    /**
     * Verify every chained audit log in chronological order alongside full blockchain ledger integrity.
     *
     * @return array<string, mixed>
     */
    public function verifyFullChain(?User $verifier = null, ?string $requestId = null): array
    {
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();

        $ledgerIntegrity = $this->blockchainLedger->verifyChainIntegrity();

        $logs = Log::query()
            ->whereNotNull('payload_hash')
            ->orderBy('id')
            ->get();

        $validCount = 0;
        $tamperedLogIds = [];

        foreach ($logs as $log) {
            $verification = $this->verifyLog($log, $verifier, $resolvedRequestId);
            if ($verification->is_valid) {
                $validCount++;
            } else {
                $tamperedLogIds[] = (int) $log->id;
            }
        }

        $ledgerValid = (bool) ($ledgerIntegrity['valid'] ?? false);

        return [
            'is_valid' => $tamperedLogIds === [] && $ledgerValid,
            'total_logs_checked' => $logs->count(),
            'valid_logs_count' => $validCount,
            'tampered_logs_count' => count($tamperedLogIds),
            'tampered_log_ids' => $tamperedLogIds,
            'ledger_integrity' => $ledgerIntegrity,
            'verified_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'request_id' => $resolvedRequestId,
        ];
    }

    /**
     * Regenerate the AI-assisted compliance summary for an existing audit log without
     * altering any hashed fields.
     */
    public function regenerateSummary(Log $log): Log
    {
        $log->loadMissing('user');

        $redactedPayload = $this->redactor->redactPayload(
            is_array($log->action_payload) ? $log->action_payload : []
        );

        $summaryInput = [
            'actor_id' => (int) $log->user_id,
            'actor_name' => $this->redactor->sanitizeText((string) ($log->user?->name ?? 'Unknown'), 120, false),
            'actor_role' => (string) ($log->actor_role ?: ($log->user ? $this->userAccessGateway->resolveRole($log->user) : 'unknown')),
            'module' => (string) ($log->module ?? 'system'),
            'event_type' => (string) ($log->event_type ?? 'general'),
            'action' => $this->redactor->sanitizeText((string) $log->action, 500, true),
            'payload' => $redactedPayload,
            'timestamp' => $log->timestamp?->utc()->format('Y-m-d\TH:i:s\Z') ?? '',
            'request_id' => $log->request_id,
        ];

        $result = $this->aiSummarizer->summarize(
            $summaryInput,
            (string) ($log->blockchain_tx_hash ?? $log->payload_hash ?? '')
        );

        $log->forceFill([
            'summarize_message' => $result->summary,
            'ai_provider' => $result->provider,
            'ai_summary_status' => $result->status,
        ])->save();

        return $log->fresh(['user', 'verifications']);
    }

    /**
     * @param  array<string, mixed>  $redactedPayload
     * @return array<string, mixed>
     */
    private function buildSummaryInput(
        User $actor,
        string $actorRole,
        string $module,
        string $eventType,
        string $action,
        array $redactedPayload,
        string $timestampIso,
        string $requestId
    ): array {
        return [
            'actor_id' => (int) $actor->id,
            'actor_name' => $this->redactor->sanitizeText((string) $actor->name, 120, false),
            'actor_role' => $actorRole,
            'module' => $module,
            'event_type' => $eventType,
            'action' => $action,
            'payload' => $redactedPayload,
            'timestamp' => $timestampIso,
            'request_id' => $requestId,
        ];
    }
}
