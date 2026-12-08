<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: REST API controller exposing endpoints for listing, inspecting, recording,
 *              verifying, full-chain auditing, and AI-summarizing immutable audit logs.
 */

namespace App\Http\Controllers\Api;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditAiAskRequest;
use App\Http\Requests\Audit\AuditAiDigestRequest;
use App\Http\Requests\Audit\AuditAiInvestigateRequest;
use App\Http\Requests\Audit\AuditLogIndexRequest;
use App\Http\Requests\Audit\StoreAuditLogRequest;
use App\Http\Requests\Audit\SummarizeAuditLogRequest;
use App\Http\Requests\Audit\VerifyAuditLogRequest;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\AuditVerificationResource;
use App\Models\Log;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Services\Audit\AuditAiForensicsService;
use App\Services\Audit\AuditHashChainService;
use App\Support\StandardApiResponse;
use BackedEnum;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log as SystemLog;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AuditLogApiController extends Controller
{
    private const MAX_EXPORT_ROWS = 5000;
    private const EXPORT_CHUNK_SIZE = 250;

    public function __construct(
        private readonly AuditManagementFacade $auditFacade,
        private readonly AuditHashChainService $hashChainService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
        private readonly AuditAiForensicsService $forensicsService,
    ) {
    }

    /**
     * List paginated and filtered audit logs (Faculty Admin only).
     */
    public function index(AuditLogIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Log::class);

        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 20);

        $paginator = $this->buildFilteredQuery($validated)
            ->with([
                'user:id,name,email,role,status',
                'latestVerification.verifiedBy:id,name,email',
            ])
            ->orderByDesc('id')
            ->paginate($perPage);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit Logs Retrieved',
            desc: 'Paginated blockchain-anchored audit logs retrieved successfully.',
            data: [
                'items' => AuditLogResource::collection($paginator->items())->resolve($request),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
        );
    }

    /**
     * Retrieve aggregated audit log, verification, and blockchain ledger statistics (Faculty Admin only).
     */
    public function stats(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Log::class);

        $stats = $this->auditFacade->getAuditStats();

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit Statistics Retrieved',
            desc: 'Aggregated blockchain audit log and ledger integrity statistics retrieved successfully.',
            data: $stats,
        );
    }

    /**
     * Probe active blockchain ledger connectivity and summarize anchored/unanchored counts (Faculty Admin only).
     */
    public function chainHealth(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Log::class);

        $health = $this->auditFacade->getBlockchainHealth();
        $reachable = (bool) ($health['reachable'] ?? false);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Blockchain Health Retrieved',
            desc: $reachable
                ? 'Blockchain ledger health probe and audit summary retrieved successfully.'
                : 'Blockchain ledger is currently unreachable; returning fail-soft status and audit summary.',
            data: $health,
        );
    }

    /**
     * Stream filtered audit logs as UTF-8 CSV with CSV formula injection neutralization (Faculty Admin only).
     */
    public function export(AuditLogIndexRequest $request): StreamedResponse
    {
        Gate::authorize('export', Log::class);

        $validated = $request->validated();
        $requestId = StandardApiResponse::resolveRequestId($request);
        $filename = 'attendchain-audit-logs-'.now()->utc()->format('Ymd-His').'.csv';

        $columns = [
            'id',
            'request_id',
            'timestamp',
            'actor_id',
            'actor_name',
            'actor_email',
            'actor_role',
            'module',
            'event_type',
            'action',
            'verification_status',
            'payload_hash',
            'previous_hash',
            'blockchain_provider',
            'blockchain_block_index',
            'blockchain_tx_hash',
            'ai_provider',
            'ai_summary_status',
            'summarize_message',
            'ip',
        ];

        return response()->stream(function () use ($validated, $columns): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            try {
                fputcsv($handle, $columns, ',', '"', '');

                $exported = 0;
                $lastId = null;

                while ($exported < self::MAX_EXPORT_ROWS) {
                    $batchSize = min(self::EXPORT_CHUNK_SIZE, self::MAX_EXPORT_ROWS - $exported);

                    $query = $this->buildFilteredQuery($validated)
                        ->with('user:id,name,email,role');

                    if ($lastId !== null) {
                        $query->where('id', '<', $lastId);
                    }

                    $rows = $query
                        ->orderByDesc('id')
                        ->limit($batchSize)
                        ->get();

                    if ($rows->isEmpty()) {
                        break;
                    }

                    /** @var Log $log */
                    foreach ($rows as $log) {
                        $actorRole = $log->actor_role;
                        if ($actorRole === null || $actorRole === '') {
                            $userRole = $log->user?->role;
                            $actorRole = $userRole instanceof BackedEnum ? $userRole->value : (string) ($userRole ?? '');
                        }

                        fputcsv($handle, [
                            $this->sanitizeCsvCell($log->id),
                            $this->sanitizeCsvCell($log->request_id),
                            $this->sanitizeCsvCell($log->timestamp?->utc()->format('Y-m-d\TH:i:s\Z')),
                            $this->sanitizeCsvCell($log->user_id),
                            $this->sanitizeCsvCell($log->user?->name),
                            $this->sanitizeCsvCell($log->user?->email),
                            $this->sanitizeCsvCell($actorRole),
                            $this->sanitizeCsvCell($log->module),
                            $this->sanitizeCsvCell($log->event_type),
                            $this->sanitizeCsvCell($log->action),
                            $this->sanitizeCsvCell($log->verification_status),
                            $this->sanitizeCsvCell($log->payload_hash),
                            $this->sanitizeCsvCell($log->previous_hash),
                            $this->sanitizeCsvCell($log->blockchain_provider),
                            $this->sanitizeCsvCell($log->blockchain_block_index),
                            $this->sanitizeCsvCell($log->blockchain_tx_hash),
                            $this->sanitizeCsvCell($log->ai_provider),
                            $this->sanitizeCsvCell($log->ai_summary_status),
                            $this->sanitizeCsvCell($log->summarize_message),
                            $this->sanitizeCsvCell($log->ip),
                        ], ',', '"', '');

                        $exported++;
                        $lastId = (int) $log->id;
                    }

                    if ($rows->count() < $batchSize) {
                        break;
                    }
                }
            } finally {
                fclose($handle);
            }
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Request-Id' => $requestId,
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Retrieve a single audit log entry with actor details and verification history (Faculty Admin only).
     */
    public function show(Request $request, Log $log): JsonResponse
    {
        Gate::authorize('view', $log);

        $log->load([
            'user:id,name,email,role,status',
            'verifications.verifiedBy:id,name,email',
        ]);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit Log Retrieved',
            desc: sprintf('Audit log #%d retrieved with verification history.', (int) $log->id),
            data: (new AuditLogResource($log))->resolve($request),
        );
    }

    /**
     * Record a new redacted, SHA-256 chained, blockchain-anchored, AI-summarized audit log.
     */
    public function store(StoreAuditLogRequest $request): JsonResponse
    {
        $isInternalService = $request->attributes->get('attendchain_internal_service') === true;

        if (! $isInternalService) {
            Gate::authorize('create', Log::class);
        }

        if ($this->hashChainService->isHmacConfigured()) {
            $signature = $request->header('X-Audit-Signature');
            $timestampHeader = $request->header('X-Audit-Timestamp');
            $hmacTimestamp = is_string($timestampHeader) && trim($timestampHeader) !== ''
                ? $timestampHeader
                : (is_string($request->input('timestamp')) ? $request->input('timestamp') : null);

            if (! $this->hashChainService->verifyHmacSignature($signature, $hmacTimestamp, (string) $request->getContent())) {
                return StandardApiResponse::error(
                    request: $request,
                    status: 401,
                    title: 'Invalid Audit Signature',
                    desc: 'HMAC signature verification or replay timestamp window validation failed.',
                );
            }
        }

        if ((bool) config('audit_user.security.strict_ifa_tracking', false) && ! $this->hasClientTrackingField($request)) {
            return StandardApiResponse::error(
                request: $request,
                status: 422,
                title: 'Missing IFA Tracking Field',
                desc: 'Strict IFA mode requires a request_id (or X-Request-Id header) or timestamp field.',
                data: [
                    'errors' => [
                        'request_id' => ['Provide request_id or timestamp for IFA request tracking.'],
                    ],
                ],
            );
        }

        $validated = $request->validated();
        $requestId = StandardApiResponse::resolveRequestId($request);

        if (Log::query()->where('request_id', $requestId)->exists()) {
            return StandardApiResponse::error(
                request: $request,
                status: 409,
                title: 'Duplicate Audit Request',
                desc: 'An audit log entry with the provided request_id has already been recorded.',
                data: ['request_id' => $requestId],
            );
        }

        $actor = null;
        if ($isInternalService && $request->user() === null) {
            $actor = User::query()->findOrFail((int) $validated['actor_user_id']);
        } else {
            /** @var User $authUser */
            $authUser = $request->user();

            if (isset($validated['actor_user_id']) && (int) $validated['actor_user_id'] !== (int) $authUser->id) {
                if ($this->userAccessGateway->resolveRole($authUser) !== 'faculty_admin') {
                    return StandardApiResponse::error(
                        request: $request,
                        status: 403,
                        title: 'Forbidden',
                        desc: 'Only Faculty Administrators or internal services may attribute audit events to another user.',
                    );
                }

                $actor = User::query()->findOrFail((int) $validated['actor_user_id']);
            } else {
                $actor = $authUser;
            }
        }

        $log = $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: (string) $validated['module'],
            eventType: (string) $validated['event_type'],
            action: (string) $validated['action'],
            payload: is_array($validated['payload'] ?? null) ? $validated['payload'] : [],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $requestId,
            anchorOnBlockchain: (bool) ($validated['anchor_on_blockchain'] ?? true),
            generateAiSummary: (bool) ($validated['generate_ai_summary'] ?? true),
        );

        $log->loadMissing('user:id,name,email,role,status');

        return StandardApiResponse::created(
            request: $request,
            title: 'Audit Log Recorded',
            desc: 'Audit event has been redacted, hash-chained, anchored, and recorded successfully.',
            data: (new AuditLogResource($log))->resolve($request),
        );
    }

    /**
     * Verify a single audit log's hash-chain and blockchain ledger proof (Faculty Admin only).
     */
    public function verify(VerifyAuditLogRequest $request, Log $log): JsonResponse
    {
        Gate::authorize('verify', $log);

        $requestId = StandardApiResponse::resolveRequestId($request);
        $verification = $this->auditFacade->verifyLog($log, $request->user(), $requestId);
        $updatedLog = $log->fresh([
            'user:id,name,email,role,status',
            'latestVerification.verifiedBy:id,name,email',
        ]);

        $isValid = (bool) $verification->is_valid;
        $isUnanchored = ! $isValid && $updatedLog?->verification_status === Log::VERIFICATION_UNANCHORED;

        $title = match (true) {
            $isValid => 'Audit Log Verified',
            $isUnanchored => 'Audit Log Unanchored',
            default => 'Audit Log Tampering Detected',
        };

        $desc = match (true) {
            $isValid => sprintf('Audit log #%d passed hash-chain and blockchain proof verification.', (int) $log->id),
            $isUnanchored => sprintf(
                'Audit log #%d passed local hash-chain verification but is not yet anchored on a blockchain ledger.',
                (int) $log->id
            ),
            default => sprintf(
                'Audit log #%d failed integrity verification: %s',
                (int) $log->id,
                (string) ($verification->discrepancy_reason ?? 'Cryptographic hash mismatch.')
            ),
        };

        return StandardApiResponse::ok(
            request: $request,
            title: $title,
            desc: $desc,
            data: [
                'is_valid' => $isValid,
                'verification' => (new AuditVerificationResource($verification))->resolve($request),
                'audit_log' => (new AuditLogResource($updatedLog))->resolve($request),
            ],
        );
    }

    /**
     * Anchor an unanchored audit log onto the active blockchain ledger (Faculty Admin only).
     */
    public function anchor(Request $request, Log $log): JsonResponse
    {
        Gate::authorize('anchor', $log);

        $requestId = StandardApiResponse::resolveRequestId($request);

        try {
            $anchoredLog = $this->auditFacade->reanchorLog($log, $request->user(), $requestId);
        } catch (DomainException $exception) {
            return StandardApiResponse::error(
                request: $request,
                status: 409,
                title: 'Audit Log Cannot Be Anchored',
                desc: $exception->getMessage(),
                data: ['log_id' => (int) $log->id],
            );
        } catch (Throwable $exception) {
            SystemLog::warning('AuditLogApiController re-anchor failed', [
                'log_id' => (int) $log->id,
                'request_id' => $requestId,
                'error' => $exception->getMessage(),
            ]);

            return StandardApiResponse::error(
                request: $request,
                status: 502,
                title: 'Blockchain Anchor Failed',
                desc: 'Unable to anchor audit log onto the active blockchain ledger. Please try again later.',
                data: ['log_id' => (int) $log->id],
            );
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit Log Anchored',
            desc: sprintf(
                'Audit log #%d anchored to blockchain ledger (%s) successfully.',
                (int) $anchoredLog->id,
                (string) ($anchoredLog->blockchain_provider ?? 'unknown')
            ),
            data: (new AuditLogResource($anchoredLog))->resolve($request),
        );
    }

    /**
     * Verify the entire audit hash chain and underlying blockchain ledger (Faculty Admin only).
     */
    public function verifyChain(Request $request): JsonResponse
    {
        Gate::authorize('verify', Log::class);

        $requestId = StandardApiResponse::resolveRequestId($request);
        $report = $this->auditFacade->verifyFullChain($request->user(), $requestId);
        $isValid = (bool) ($report['is_valid'] ?? false);
        $hasTampering = (int) ($report['tampered_logs_count'] ?? 0) > 0;
        $hasUnanchored = (int) ($report['unanchored_logs_count'] ?? 0) > 0;
        $activeLedgerValid = (bool) ($report['ledger_integrity']['valid'] ?? false);

        $title = match (true) {
            $isValid => 'Audit Chain Verified',
            ! $hasTampering && $hasUnanchored && $activeLedgerValid => 'Audit Chain Contains Unanchored Logs',
            default => 'Audit Chain Integrity Violation Detected',
        };

        $desc = match (true) {
            $isValid => 'All chained audit log records and blockchain ledger blocks passed integrity checks.',
            ! $hasTampering && $hasUnanchored && $activeLedgerValid => 'Local hash chain is intact, but one or more audit logs are not yet anchored on a blockchain ledger.',
            default => 'Integrity violations were detected across one or more audit logs or blockchain blocks.',
        };

        return StandardApiResponse::ok(
            request: $request,
            title: $title,
            desc: $desc,
            data: $report,
        );
    }

    /**
     * Regenerate the AI-assisted compliance summary for an existing audit log (Faculty Admin only).
     */
    public function summarize(SummarizeAuditLogRequest $request, Log $log): JsonResponse
    {
        Gate::authorize('summarize', $log);

        $tier = $this->resolveTier($request->validated(), 'fast');
        $updatedLog = $this->auditFacade->regenerateSummary($log, $tier);
        $resourceData = (new AuditLogResource($updatedLog))->resolve($request);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit Summary Regenerated',
            desc: sprintf('Audit log #%d narrative summary regenerated successfully.', (int) $log->id),
            data: array_merge($resourceData, [
                'tier' => $tier,
                'ai_provider' => $updatedLog->ai_provider,
                'ai_summary_status' => $updatedLog->ai_summary_status,
            ]),
        );
    }

    /**
     * Generate an AI-assisted executive compliance digest across filtered audit logs (Faculty Admin only).
     */
    public function aiDigest(AuditAiDigestRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Log::class);

        $validated = $request->validated();
        $tier = $this->resolveTier($validated, 'deep');
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 60;
        $filters = Arr::only($validated, [
            'module',
            'event_type',
            'verification_status',
            'actor_id',
            'date_from',
            'date_to',
            'search',
        ]);

        $digest = $this->forensicsService->buildDigest($filters, $tier, $limit);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit AI Digest Generated',
            desc: 'AI forensic compliance digest generated successfully.',
            data: $digest,
        );
    }

    /**
     * Investigate a specific audit log or scan the filtered chain for anomalies (Faculty Admin only).
     */
    public function aiInvestigate(AuditAiInvestigateRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Log::class);

        $validated = $request->validated();
        $logId = isset($validated['log_id']) ? (int) $validated['log_id'] : null;

        if ($logId !== null && ! Log::query()->whereKey($logId)->exists()) {
            return StandardApiResponse::error(
                request: $request,
                status: 404,
                title: 'Audit Log Not Found',
                desc: sprintf('Audit log #%d could not be found for forensic investigation.', $logId),
                data: ['log_id' => $logId],
            );
        }

        $tier = $this->resolveTier($validated, 'deep');
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 60;
        $filters = Arr::only($validated, [
            'module',
            'event_type',
            'verification_status',
            'date_from',
            'date_to',
        ]);

        $investigation = $this->forensicsService->investigate($logId, $filters, $tier, $limit);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit Forensic Investigation Completed',
            desc: $logId !== null
                ? sprintf('Forensic investigation completed for audit log #%d.', $logId)
                : 'Chain-wide forensic anomaly investigation completed successfully.',
            data: $investigation,
        );
    }

    /**
     * Answer a natural-language forensic audit question grounded in redacted audit logs (Faculty Admin only).
     */
    public function aiAsk(AuditAiAskRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Log::class);

        $validated = $request->validated();
        $question = (string) $validated['question'];
        $tier = $this->resolveTier($validated, 'deep');
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 50;
        $filters = Arr::only($validated, [
            'module',
            'event_type',
            'verification_status',
            'date_from',
            'date_to',
        ]);

        $answer = $this->forensicsService->ask($question, $filters, $tier, $limit);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit AI Query Answered',
            desc: 'Grounded forensic audit Q&A response generated successfully.',
            data: $answer,
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveTier(array $validated, string $default = 'deep'): string
    {
        $raw = $validated['tier'] ?? null;

        return is_string($raw) && trim($raw) !== ''
            ? strtolower(trim($raw))
            : $default;
    }

    /**
     * Build a filtered Log Eloquent query shared by index() and export().
     *
     * @param  array<string, mixed>  $validated
     */
    private function buildFilteredQuery(array $validated): Builder
    {
        return Log::query()
            ->forModule($validated['module'] ?? null)
            ->forEventType($validated['event_type'] ?? null)
            ->withVerificationStatus($validated['verification_status'] ?? null)
            ->forActor(isset($validated['user_id']) ? (int) $validated['user_id'] : null)
            ->inDateRange($validated['date_from'] ?? null, $validated['date_to'] ?? null)
            ->search($validated['search'] ?? null);
    }

    /**
     * Confirm whether the client explicitly supplied an IFA request tracking field.
     */
    private function hasClientTrackingField(Request $request): bool
    {
        $candidates = [
            $request->header('X-Request-Id'),
            $request->input('request_id'),
            $request->input('timestamp'),
            $request->input('timeStamp'),
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && trim($value) !== '') {
                return true;
            }

            if (is_int($value) || is_float($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Neutralize spreadsheet CSV formula injection by prefixing risky leading characters with "'".
     */
    private function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $string = (string) $value;
        if ($string === '') {
            return '';
        }

        $triggerChars = ['=', '+', '-', '@', "\t", "\r"];
        if (in_array($string[0], $triggerChars, true)) {
            return "'".$string;
        }

        $trimmedLeft = ltrim($string, ' ');
        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], $triggerChars, true)) {
            return "'".$string;
        }

        return $string;
    }
}
