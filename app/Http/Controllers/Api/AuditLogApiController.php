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
use App\Http\Requests\Audit\AuditLogIndexRequest;
use App\Http\Requests\Audit\StoreAuditLogRequest;
use App\Http\Requests\Audit\VerifyAuditLogRequest;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\AuditVerificationResource;
use App\Models\Log;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Services\Audit\AuditHashChainService;
use App\Support\StandardApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogApiController extends Controller
{
    public function __construct(
        private readonly AuditManagementFacade $auditFacade,
        private readonly AuditHashChainService $hashChainService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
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

        $paginator = Log::query()
            ->with([
                'user:id,name,email,role,status',
                'latestVerification.verifiedBy:id,name,email',
            ])
            ->forModule($validated['module'] ?? null)
            ->forEventType($validated['event_type'] ?? null)
            ->withVerificationStatus($validated['verification_status'] ?? null)
            ->forActor(isset($validated['user_id']) ? (int) $validated['user_id'] : null)
            ->inDateRange($validated['date_from'] ?? null, $validated['date_to'] ?? null)
            ->search($validated['search'] ?? null)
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

        return StandardApiResponse::ok(
            request: $request,
            title: $isValid ? 'Audit Log Verified' : 'Audit Log Tampering Detected',
            desc: $isValid
                ? sprintf('Audit log #%d passed hash-chain and blockchain proof verification.', (int) $log->id)
                : sprintf(
                    'Audit log #%d failed integrity verification: %s',
                    (int) $log->id,
                    (string) ($verification->discrepancy_reason ?? 'Cryptographic hash mismatch.')
                ),
            data: [
                'is_valid' => $isValid,
                'verification' => (new AuditVerificationResource($verification))->resolve($request),
                'audit_log' => (new AuditLogResource($updatedLog))->resolve($request),
            ],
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

        return StandardApiResponse::ok(
            request: $request,
            title: $isValid ? 'Audit Chain Verified' : 'Audit Chain Integrity Violation Detected',
            desc: $isValid
                ? 'All chained audit log records and blockchain ledger blocks passed integrity checks.'
                : 'Integrity violations were detected across one or more audit logs or blockchain blocks.',
            data: $report,
        );
    }

    /**
     * Regenerate the AI-assisted compliance summary for an existing audit log (Faculty Admin only).
     */
    public function summarize(Request $request, Log $log): JsonResponse
    {
        Gate::authorize('summarize', $log);

        $updatedLog = $this->auditFacade->regenerateSummary($log);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Audit Summary Regenerated',
            desc: sprintf('Audit log #%d narrative summary regenerated successfully.', (int) $log->id),
            data: (new AuditLogResource($updatedLog))->resolve($request),
        );
    }
}
