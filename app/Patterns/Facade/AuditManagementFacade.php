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
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditVerification;
use App\Models\Log;
use App\Models\User;
use App\Patterns\Adapter\Blockchain\Adaptees\EmbeddedHashChainEngine;
use App\Patterns\Adapter\Blockchain\Adaptees\LocalBlockchainHttpClient;
use App\Patterns\Adapter\Blockchain\EmbeddedHashChainAdapter;
use App\Patterns\Adapter\Blockchain\LocalBlockchainApiAdapter;
use App\Services\Audit\AuditHashChainService;
use App\Services\Audit\AuditPayloadRedactor;
use App\Services\Integration\NotificationServiceClient;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log as SystemLog;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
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
        bool $generateAiSummary = true,
        ?string $actorRoleOverride = null
    ): Log {
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();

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
        $cleanRoleOverride = $actorRoleOverride !== null
            ? $this->redactor->sanitizeText($actorRoleOverride, 30, false)
            : '';
        $actorRole = $cleanRoleOverride !== ''
            ? $cleanRoleOverride
            : $this->userAccessGateway->resolveRole($actor);
        $eventTime = now()->utc()->startOfSecond();
        $eventTimeIso = $eventTime->format('Y-m-d\TH:i:s\Z');
        $cleanIp = mb_substr(trim((string) ($ipAddress ?: '127.0.0.1')), 0, 255);
        $cleanUa = mb_substr(
            $this->redactor->sanitizeText((string) ($userAgent ?: 'AttendChain/System'), 1000, false),
            0,
            1000
        );

        $fallbackSummary = sprintf(
            '[%s | %s] %s',
            $cleanModule,
            $cleanEventType,
            $cleanAction
        );
        $activeBlockchainProvider = $this->blockchainLedger->providerName();
        $initialVerificationStatus = $anchorOnBlockchain
            ? Log::VERIFICATION_PENDING
            : Log::VERIFICATION_UNANCHORED;

        // Keep DB transaction short and row-locked (no external HTTP/AI calls inside lock)
        // so concurrent writes serialize cleanly without forking the hash chain.
        /** @var Log $log */
        $log = DB::transaction(function () use (
            $actor,
            &$resolvedRequestId,
            $cleanModule,
            $cleanEventType,
            $cleanAction,
            $redactedPayload,
            $fallbackSummary,
            $actorRole,
            $eventTime,
            $eventTimeIso,
            $cleanIp,
            $cleanUa,
            $activeBlockchainProvider,
            $anchorOnBlockchain,
            $initialVerificationStatus
        ): Log {
            $previousHash = $this->hashChainService->latestPreviousHash(lockForUpdate: true);

            // Ensure multi-event internal workflows sharing an HTTP X-Request-Id never collide on the unique column.
            if (Log::query()->where('request_id', $resolvedRequestId)->exists()) {
                $resolvedRequestId = mb_substr($resolvedRequestId, 0, 55).'-'.Str::lower(Str::random(8));
            }

            $payloadHash = $this->hashChainService->computePayloadHash(
                userId: (int) $actor->id,
                module: $cleanModule,
                eventType: $cleanEventType,
                action: $cleanAction,
                payload: $redactedPayload,
                timestampUtc: $eventTimeIso,
                previousHash: $previousHash,
            );

            return Log::query()->create([
                'user_id' => (int) $actor->id,
                'request_id' => $resolvedRequestId,
                'module' => $cleanModule,
                'event_type' => $cleanEventType,
                'actor_role' => $actorRole,
                'action' => $cleanAction,
                'action_payload' => $redactedPayload,
                'summarize_message' => $fallbackSummary,
                'ip' => $cleanIp,
                'ua' => $cleanUa,
                'timestamp' => $eventTime,
                'payload_hash' => $payloadHash,
                'previous_hash' => $previousHash,
                'blockchain_tx_hash' => null,
                'blockchain_block_index' => null,
                'blockchain_provider' => $anchorOnBlockchain ? $activeBlockchainProvider : null,
                'verification_status' => $initialVerificationStatus,
                'verified_at' => null,
                'ai_provider' => null,
                'ai_summary_status' => Log::AI_STATUS_PENDING,
            ]);
        });

        // Execute blockchain anchoring and AI summarization AFTER DB lock release.
        $metadataUpdates = [];
        $blockchainTxHash = null;

        if ($anchorOnBlockchain) {
            try {
                $receipt = $this->blockchainLedger->anchorHash((string) $log->payload_hash, [
                    'module' => $cleanModule,
                    'event_type' => $cleanEventType,
                    'actor_id' => (int) $actor->id,
                    'actor_role' => $actorRole,
                    'previous_hash' => (string) $log->previous_hash,
                    'request_id' => $resolvedRequestId,
                    'emitted_at' => $eventTimeIso,
                ]);

                $blockchainTxHash = $receipt->txHash;
                $metadataUpdates['blockchain_tx_hash'] = $receipt->txHash;
                $metadataUpdates['blockchain_block_index'] = $receipt->blockIndex;
                $metadataUpdates['blockchain_provider'] = $receipt->provider;
                $metadataUpdates['verification_status'] = $receipt->anchored
                    ? Log::VERIFICATION_VERIFIED
                    : Log::VERIFICATION_PENDING;
                $metadataUpdates['verified_at'] = $receipt->anchored ? now()->utc() : null;
            } catch (Throwable $exception) {
                SystemLog::warning('AuditManagementFacade blockchain anchor failed', [
                    'log_id' => (int) $log->id,
                    'request_id' => $resolvedRequestId,
                    'provider' => $activeBlockchainProvider,
                    'error' => $exception->getMessage(),
                ]);
                $metadataUpdates['blockchain_provider'] = $activeBlockchainProvider;
                $metadataUpdates['verification_status'] = Log::VERIFICATION_FAILED;
            }
        }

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
                    (string) ($blockchainTxHash ?? $log->payload_hash)
                );
                $metadataUpdates['summarize_message'] = $aiResult->summary;
                $metadataUpdates['ai_provider'] = $aiResult->provider;
                $metadataUpdates['ai_summary_status'] = $aiResult->status;
            } catch (Throwable $exception) {
                SystemLog::warning('AuditManagementFacade AI summary failed', [
                    'log_id' => (int) $log->id,
                    'request_id' => $resolvedRequestId,
                    'provider' => $this->aiSummarizer->providerName(),
                    'error' => $exception->getMessage(),
                ]);
                $metadataUpdates['ai_provider'] = $this->aiSummarizer->providerName();
                $metadataUpdates['ai_summary_status'] = Log::AI_STATUS_FAILED;
            }
        }

        if ($metadataUpdates !== []) {
            // Only update anchor & AI metadata columns — never mutate hashed audit fields.
            $log->forceFill($metadataUpdates)->save();
        }

        return $log->load('user');
    }

    /**
     * Recompute an audit log's hash, validate previous-hash chaining and blockchain anchor
     * against the ledger adapter that originally anchored it, persist an AuditVerification
     * record, and optionally alert Admins when genuine tampering is detected.
     */
    public function verifyLog(
        Log $log,
        ?User $verifier = null,
        ?string $requestId = null,
        bool $notifyOnFailure = true
    ): AuditVerification {
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();

        $computedHash = $this->hashChainService->computeHashForLog($log);
        $storedHashMatches = $this->hashChainService->hashesEqual($log->payload_hash, $computedHash);

        $expectedPreviousHash = $this->hashChainService->resolveExpectedPreviousHash($log);
        $previousHashValid = $this->hashChainService->hashesEqual($expectedPreviousHash, $log->previous_hash);

        $hasTxHash = $log->blockchain_tx_hash !== null && trim($log->blockchain_tx_hash) !== '';
        $blockchainMatch = false;
        $blockchainHash = $log->blockchain_tx_hash;
        $blockchainProvider = $log->blockchain_provider ?: $this->blockchainLedger->providerName();
        $blockchainReason = null;

        if (! $hasTxHash) {
            $blockchainReason = 'Audit log does not have an anchored blockchain transaction hash.';
        } else {
            $ledger = $this->resolveLedgerForLog($log);

            try {
                $bcResult = $ledger->verifyHash((string) $log->blockchain_tx_hash, $computedHash);
                $blockchainMatch = $bcResult->matched;
                $blockchainHash = $bcResult->txHash ?: $log->blockchain_tx_hash;
                $blockchainProvider = $bcResult->provider;
                $blockchainReason = $bcResult->reason;
            } catch (Throwable $exception) {
                $blockchainMatch = false;
                $blockchainProvider = $ledger->providerName();
                $blockchainReason = 'Blockchain verification error: '.$exception->getMessage();
            }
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

        $isUnanchoredOnly = $storedHashMatches && $previousHashValid && ! $hasTxHash;
        $isValid = $storedHashMatches && $previousHashValid && $blockchainMatch;
        $discrepancyReason = $isValid ? null : implode(' ', $discrepancies);
        $verifiedAt = now()->utc();

        $verificationStatus = match (true) {
            $isValid => Log::VERIFICATION_VERIFIED,
            $isUnanchoredOnly => Log::VERIFICATION_UNANCHORED,
            default => Log::VERIFICATION_TAMPERED,
        };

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
            'verification_status' => $verificationStatus,
            'verified_at' => $verifiedAt,
        ])->save();

        if (! $isValid && ! $isUnanchoredOnly && $notifyOnFailure) {
            $this->notificationClient->notifyAdminsOfTampering($log, $verification, $resolvedRequestId);
        }

        return $verification->load(['log', 'verifiedBy']);
    }

    /**
     * Anchor an unanchored audit log onto the currently active blockchain ledger after
     * confirming its local SHA-256 payload hash and previous-hash link are intact.
     *
     * @throws DomainException When already anchored or local hash-chain integrity check fails (409).
     */
    public function reanchorLog(
        Log $log,
        ?User $actor = null,
        ?string $requestId = null
    ): Log {
        if ($log->blockchain_tx_hash !== null && trim($log->blockchain_tx_hash) !== '') {
            throw new DomainException('Audit log is already anchored to a blockchain ledger.', 409);
        }

        if ($log->payload_hash === null || trim($log->payload_hash) === '') {
            throw new DomainException(
                'Cannot anchor an audit log whose local hash-chain integrity check failed.',
                409
            );
        }

        $computedHash = $this->hashChainService->computeHashForLog($log);
        $storedHashMatches = $this->hashChainService->hashesEqual($log->payload_hash, $computedHash);
        $expectedPreviousHash = $this->hashChainService->resolveExpectedPreviousHash($log);
        $previousHashValid = $this->hashChainService->hashesEqual($expectedPreviousHash, $log->previous_hash);

        if (! $storedHashMatches || ! $previousHashValid) {
            throw new DomainException(
                'Cannot anchor an audit log whose local hash-chain integrity check failed.',
                409
            );
        }

        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();

        $emittedAt = $log->timestamp !== null
            ? $log->timestamp->utc()->format('Y-m-d\TH:i:s\Z')
            : now()->utc()->format('Y-m-d\TH:i:s\Z');

        $receipt = $this->blockchainLedger->anchorHash((string) $log->payload_hash, [
            'module' => (string) ($log->module ?? 'system'),
            'event_type' => (string) ($log->event_type ?? 'general'),
            'actor_id' => (int) $log->user_id,
            'actor_role' => (string) ($log->actor_role ?? 'unknown'),
            'previous_hash' => (string) ($log->previous_hash ?: AuditHashChainService::GENESIS_PREVIOUS_HASH),
            'request_id' => $resolvedRequestId,
            'original_request_id' => $log->request_id,
            'log_id' => (int) $log->id,
            'reanchored' => true,
            'emitted_at' => $emittedAt,
        ]);

        if (! $receipt->anchored || trim($receipt->txHash) === '') {
            throw new RuntimeException('Blockchain ledger did not return a confirmed anchor receipt.');
        }

        $verifiedAt = now()->utc();

        DB::transaction(function () use ($log, $actor, $resolvedRequestId, $computedHash, $receipt, $verifiedAt): void {
            // Only update anchoring & verification metadata — never mutate hashed audit fields.
            $log->forceFill([
                'blockchain_tx_hash' => $receipt->txHash,
                'blockchain_block_index' => $receipt->blockIndex,
                'blockchain_provider' => $receipt->provider,
                'verification_status' => Log::VERIFICATION_VERIFIED,
                'verified_at' => $verifiedAt,
            ])->save();

            AuditVerification::query()->create([
                'log_id' => (int) $log->id,
                'verified_by_user_id' => $actor?->id,
                'request_id' => $resolvedRequestId,
                'computed_hash' => $computedHash,
                'blockchain_hash' => $receipt->txHash,
                'previous_hash_valid' => true,
                'blockchain_match' => true,
                'is_valid' => true,
                'discrepancy_reason' => null,
                'provider' => $receipt->provider,
                'verified_at' => $verifiedAt,
            ]);
        });

        /** @var Log $fresh */
        $fresh = $log->fresh(['user', 'latestVerification.verifiedBy']) ?? $log;

        return $fresh;
    }

    /**
     * Verify every chained audit log in chronological order alongside active and referenced
     * provider blockchain ledgers, emitting at most ONE consolidated admin alert per run.
     *
     * @return array<string, mixed>
     */
    public function verifyFullChain(?User $verifier = null, ?string $requestId = null): array
    {
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? mb_substr(trim($requestId), 0, 64)
            : (string) Str::uuid();

        $activeProvider = $this->blockchainLedger->providerName();
        $ledgerIntegrity = $this->blockchainLedger->verifyChainIntegrity();

        $logs = Log::query()
            ->whereNotNull('payload_hash')
            ->orderBy('id')
            ->get();

        $providerLedgers = [
            $activeProvider => $ledgerIntegrity,
        ];

        $anchoredProviders = $logs
            ->filter(static fn (Log $log): bool => $log->blockchain_tx_hash !== null && trim($log->blockchain_tx_hash) !== '')
            ->map(static fn (Log $log): string => trim((string) ($log->blockchain_provider ?: $activeProvider)))
            ->filter(static fn (string $provider): bool => $provider !== '')
            ->unique()
            ->values()
            ->all();

        foreach ($anchoredProviders as $provider) {
            if (! array_key_exists($provider, $providerLedgers)) {
                $providerLedgers[$provider] = $this->resolveLedgerForProvider($provider)->verifyChainIntegrity();
            }
        }

        $validCount = 0;
        $tamperedLogIds = [];
        $unanchoredLogIds = [];

        foreach ($logs as $log) {
            $verification = $this->verifyLog($log, $verifier, $resolvedRequestId, notifyOnFailure: false);
            if ($verification->is_valid) {
                $validCount++;
            } elseif ($log->verification_status === Log::VERIFICATION_UNANCHORED) {
                $unanchoredLogIds[] = (int) $log->id;
            } else {
                $tamperedLogIds[] = (int) $log->id;
            }
        }

        if ($anchoredProviders === []) {
            $ledgerValid = (bool) ($ledgerIntegrity['valid'] ?? false);
        } else {
            $ledgerValid = true;
            foreach ($anchoredProviders as $provider) {
                if (! (bool) ($providerLedgers[$provider]['valid'] ?? false)) {
                    $ledgerValid = false;
                    break;
                }
            }
        }

        if ($tamperedLogIds !== [] || ! $ledgerValid) {
            $alertLedgerIntegrity = $ledgerIntegrity;
            if (! $ledgerValid && (bool) ($ledgerIntegrity['valid'] ?? false)) {
                foreach ($anchoredProviders as $provider) {
                    if (! (bool) ($providerLedgers[$provider]['valid'] ?? false)) {
                        $alertLedgerIntegrity = $providerLedgers[$provider];
                        break;
                    }
                }
            }

            $this->notificationClient->notifyAdminsOfChainAuditFailure(
                tamperedLogIds: $tamperedLogIds,
                ledgerIntegrity: $alertLedgerIntegrity,
                totalChecked: $logs->count(),
                requestId: $resolvedRequestId,
            );
        }

        return [
            'is_valid' => $tamperedLogIds === [] && $unanchoredLogIds === [] && $ledgerValid,
            'total_logs_checked' => $logs->count(),
            'valid_logs_count' => $validCount,
            'tampered_logs_count' => count($tamperedLogIds),
            'tampered_log_ids' => $tamperedLogIds,
            'unanchored_logs_count' => count($unanchoredLogIds),
            'unanchored_log_ids' => $unanchoredLogIds,
            'ledger_integrity' => $ledgerIntegrity,
            'provider_ledgers' => $providerLedgers,
            'verified_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'request_id' => $resolvedRequestId,
        ];
    }

    /**
     * Compute aggregated audit log, verification, adapter, and blockchain ledger statistics
     * using pure Eloquent ORM queries (no raw SQL).
     *
     * @return array<string, mixed>
     */
    public function getAuditStats(): array
    {
        $totalLogs = 0;
        $byVerificationStatus = [
            Log::VERIFICATION_VERIFIED => 0,
            Log::VERIFICATION_TAMPERED => 0,
            Log::VERIFICATION_UNANCHORED => 0,
            Log::VERIFICATION_PENDING => 0,
            Log::VERIFICATION_FAILED => 0,
        ];
        $byModule = [];
        $byBlockchainProvider = [];
        $byAiSummaryStatus = [
            Log::AI_STATUS_GENERATED => 0,
            Log::AI_STATUS_FALLBACK => 0,
            Log::AI_STATUS_PENDING => 0,
            Log::AI_STATUS_FAILED => 0,
        ];

        Log::query()
            ->select([
                'id',
                'verification_status',
                'module',
                'blockchain_provider',
                'ai_summary_status',
            ])
            ->chunkById(1000, function (Collection $chunk) use (
                &$totalLogs,
                &$byVerificationStatus,
                &$byModule,
                &$byBlockchainProvider,
                &$byAiSummaryStatus
            ): void {
                /** @var Log $row */
                foreach ($chunk as $row) {
                    $totalLogs++;

                    $statusKey = ($row->verification_status !== null && $row->verification_status !== '')
                        ? (string) $row->verification_status
                        : Log::VERIFICATION_PENDING;
                    $byVerificationStatus[$statusKey] = ($byVerificationStatus[$statusKey] ?? 0) + 1;

                    $moduleKey = ($row->module !== null && $row->module !== '')
                        ? (string) $row->module
                        : 'unknown';
                    $byModule[$moduleKey] = ($byModule[$moduleKey] ?? 0) + 1;

                    $providerKey = ($row->blockchain_provider !== null && $row->blockchain_provider !== '')
                        ? (string) $row->blockchain_provider
                        : 'unanchored';
                    $byBlockchainProvider[$providerKey] = ($byBlockchainProvider[$providerKey] ?? 0) + 1;

                    $aiStatusKey = ($row->ai_summary_status !== null && $row->ai_summary_status !== '')
                        ? (string) $row->ai_summary_status
                        : Log::AI_STATUS_PENDING;
                    $byAiSummaryStatus[$aiStatusKey] = ($byAiSummaryStatus[$aiStatusKey] ?? 0) + 1;
                }
            });

        ksort($byModule);
        ksort($byBlockchainProvider);

        $latestLog = Log::query()
            ->select(['id', 'timestamp'])
            ->orderByDesc('timestamp')
            ->orderByDesc('id')
            ->first();

        return [
            'total_logs' => $totalLogs,
            'by_verification_status' => $byVerificationStatus,
            'by_module' => $byModule,
            'by_blockchain_provider' => $byBlockchainProvider,
            'by_ai_summary_status' => $byAiSummaryStatus,
            'total_verifications' => AuditVerification::query()->count(),
            'latest_log_at' => $latestLog?->timestamp?->utc()->format('Y-m-d\TH:i:s\Z'),
            'active_blockchain_driver' => (string) config('audit_user.blockchain.driver', 'embedded'),
            'active_blockchain_provider' => $this->blockchainLedger->providerName(),
            'active_ai_driver' => (string) config('audit_user.ai.driver', 'rule_based'),
            'active_ai_provider' => $this->aiSummarizer->providerName(),
            'ledger_integrity' => $this->blockchainLedger->verifyChainIntegrity(),
        ];
    }

    /**
     * Resolve the matching Object Adapter for the provider recorded on an audit log row.
     */
    private function resolveLedgerForLog(Log $log): BlockchainLedgerInterface
    {
        return $this->resolveLedgerForProvider($log->blockchain_provider);
    }

    private function resolveLedgerForProvider(?string $provider): BlockchainLedgerInterface
    {
        if ($provider === 'local_blockchain_api') {
            return $this->blockchainLedger->providerName() === 'local_blockchain_api'
                ? $this->blockchainLedger
                : app(LocalBlockchainApiAdapter::class);
        }

        if ($provider === 'embedded_hash_chain') {
            return $this->blockchainLedger->providerName() === 'embedded_hash_chain'
                ? $this->blockchainLedger
                : app(EmbeddedHashChainAdapter::class);
        }

        return $this->blockchainLedger;
    }

    /**
     * Resolve the fallback active admin User for system- or internal-service-initiated audit events.
     */
    public function resolveSystemActor(): ?User
    {
        if (! Schema::hasTable('users')) {
            return null;
        }

        return User::query()
            ->where('role', UserRole::Admin->value)
            ->where('status', UserStatus::Active->value)
            ->orderBy('id')
            ->first();
    }

    /**
     * Probe the active blockchain ledger driver (HTTP Node server or embedded JSON chain)
     * without leaking credentials and collect database audit status counts.
     *
     * @return array<string, mixed>
     */
    public function getBlockchainHealth(): array
    {
        $rawDriver = strtolower((string) config('audit_user.blockchain.driver', 'embedded'));
        $driver = in_array($rawDriver, ['http', 'local_api'], true) ? 'http' : 'embedded';

        $rawAllowedHosts = config('audit_user.blockchain.allowed_hosts', ['127.0.0.1', 'localhost']);
        $allowedHostsList = is_array($rawAllowedHosts)
            ? $rawAllowedHosts
            : explode(',', (string) $rawAllowedHosts);
        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            $allowedHostsList
        ), static fn (string $item): bool => $item !== ''));

        $sanitizedBaseUrl = $driver === 'http'
            ? $this->sanitizeBaseUrl((string) config('audit_user.blockchain.base_url', 'http://127.0.0.1:8545'))
            : null;

        $reachable = false;
        $status = 'unreachable';
        $blockCount = null;
        $headHash = null;
        $chainValid = null;
        $serviceName = null;
        $ledgerExists = null;
        $errorMessage = null;
        $startedAt = microtime(true);

        if ($driver === 'http') {
            try {
                $httpClient = app(LocalBlockchainHttpClient::class);
                $probe = $httpClient->checkHealth();
                $payload = isset($probe['data']) && is_array($probe['data']) ? $probe['data'] : $probe;

                $reachable = (bool) ($payload['ok'] ?? $payload['reachable'] ?? true);
                $status = $reachable ? 'healthy' : 'degraded';
                $blockCount = isset($payload['chain_length'])
                    ? (int) $payload['chain_length']
                    : (isset($payload['block_count']) ? (int) $payload['block_count'] : (isset($payload['length']) ? (int) $payload['length'] : null));
                $rawHeadHash = $payload['latest_block_hash'] ?? $payload['head_hash'] ?? null;
                $headHash = is_string($rawHeadHash) && $rawHeadHash !== '' ? $rawHeadHash : null;
                $chainValid = isset($payload['valid']) ? (bool) $payload['valid'] : null;
                $rawService = $payload['service'] ?? null;
                $serviceName = is_string($rawService) && $rawService !== '' ? $this->redactor->sanitizeText($rawService, 100, false) : null;
            } catch (Throwable $exception) {
                $reachable = false;
                $status = 'unreachable';
                $errorMessage = $this->redactor->sanitizeText($exception->getMessage(), 250, true);
            }
        } else {
            try {
                $ledgerPath = (string) config(
                    'audit_user.blockchain.embedded_ledger_path',
                    storage_path('app/private/blockchain_ledger.json')
                );
                $isInMemory = $ledgerPath === ':memory:';
                $ledgerExists = $isInMemory ? true : is_file($ledgerPath);

                if ($ledgerExists) {
                    $audit = app(EmbeddedHashChainEngine::class)->auditLedgerFile();
                    $reachable = true;
                    $chainValid = (bool) ($audit['valid'] ?? false);
                    $status = $chainValid ? 'healthy' : 'degraded';
                    $blockCount = isset($audit['block_count']) ? (int) $audit['block_count'] : 0;
                    $rawHeadHash = $audit['head_hash'] ?? null;
                    $headHash = is_string($rawHeadHash) && $rawHeadHash !== '' ? $rawHeadHash : null;

                    if (! $chainValid) {
                        $errors = is_array($audit['errors'] ?? null) ? $audit['errors'] : [];
                        $errorMessage = $errors !== []
                            ? $this->redactor->sanitizeText(implode('; ', array_slice(array_map('strval', $errors), 0, 3)), 250, true)
                            : 'Embedded ledger integrity check failed.';
                    }
                } else {
                    $reachable = true;
                    $status = 'healthy';
                    $blockCount = 0;
                    $headHash = null;
                    $chainValid = true;
                }

                $serviceName = 'embedded_hash_chain';
            } catch (Throwable $exception) {
                $reachable = false;
                $status = 'unreachable';
                $errorMessage = $this->redactor->sanitizeText($exception->getMessage(), 250, true);
            }
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        $dbSummary = [
            'total_logs' => 0,
            'anchored_logs' => 0,
            'unanchored_logs' => 0,
            'tampered_logs' => 0,
            'pending_logs' => 0,
            'verified_logs' => 0,
            'failed_logs' => 0,
        ];

        if (Schema::hasTable('logs')) {
            $dbSummary = [
                'total_logs' => Log::query()->count(),
                'anchored_logs' => Log::query()
                    ->whereNotNull('blockchain_tx_hash')
                    ->where('blockchain_tx_hash', '!=', '')
                    ->count(),
                'unanchored_logs' => Log::query()->where('verification_status', Log::VERIFICATION_UNANCHORED)->count(),
                'tampered_logs' => Log::query()->where('verification_status', Log::VERIFICATION_TAMPERED)->count(),
                'pending_logs' => Log::query()->where('verification_status', Log::VERIFICATION_PENDING)->count(),
                'verified_logs' => Log::query()->where('verification_status', Log::VERIFICATION_VERIFIED)->count(),
                'failed_logs' => Log::query()->where('verification_status', Log::VERIFICATION_FAILED)->count(),
            ];
        }

        return [
            'driver' => $driver,
            'provider' => $this->blockchainLedger->providerName(),
            'base_url' => $sanitizedBaseUrl,
            'allowed_hosts' => $allowedHosts,
            'reachable' => $reachable,
            'status' => $status,
            'service' => $serviceName,
            'ledger_exists' => $ledgerExists,
            'block_count' => $blockCount,
            'head_hash' => $headHash,
            'chain_valid' => $chainValid,
            'latency_ms' => $latencyMs,
            'error' => $errorMessage,
            'db_summary' => $dbSummary,
            'checked_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * Regenerate the AI-assisted compliance summary for an existing audit log without
     * altering any hashed fields.
     */
    public function regenerateSummary(Log $log, string $tier = 'fast'): Log
    {
        $normalizedTier = strtolower(trim($tier)) === 'deep' ? 'deep' : 'fast';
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
            'payload_hash' => $log->payload_hash,
            'blockchain_tx_hash' => $log->blockchain_tx_hash,
        ];

        $result = $this->aiSummarizer->summarize(
            $summaryInput,
            (string) ($log->blockchain_tx_hash ?? $log->payload_hash ?? ''),
            ['tier' => $normalizedTier],
        );

        $log->forceFill([
            'summarize_message' => $result->summary,
            'ai_provider' => $result->provider,
            'ai_summary_status' => $result->status,
        ])->save();

        return $log->fresh(['user', 'verifications']) ?? $log;
    }

    private function sanitizeBaseUrl(string $rawUrl): string
    {
        $parts = parse_url(trim($rawUrl));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        $base = strtolower((string) $parts['scheme']).'://'.(string) $parts['host'];
        if (isset($parts['port'])) {
            $base .= ':'.(int) $parts['port'];
        }
        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') {
            $base .= '/'.ltrim((string) $parts['path'], '/');
        }

        return rtrim($base, '/');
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
