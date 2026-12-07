<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Reusable middleware automatically recording immutable, redacted audit events
 *              for successful authenticated mutating API requests without disrupting responses.
 */

namespace App\Http\Middleware;

use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Support\StandardApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordAuditEventMiddleware
{
    /** @var array<int, string> */
    private const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** @var array<int, string> */
    private const EXCLUDED_INPUT_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'credential',
        'invite_code',
    ];

    public function __construct(
        private readonly AuditManagementFacade $auditFacade
    ) {
    }

    /**
     * Automatically emit a Module 6 audit log entry after a successful authenticated mutation.
     */
    public function handle(
        Request $request,
        Closure $next,
        string $module = 'system',
        string $eventType = 'api_mutation'
    ): Response {
        $response = $next($request);

        $method = strtoupper($request->method());
        $status = $response->getStatusCode();

        if (! in_array($method, self::MUTATING_METHODS, true) || $status < 200 || $status >= 300) {
            return $response;
        }

        $rawUser = $request->user();
        $isInternalService = $request->attributes->get('attendchain_internal_service') === true
            || $request->attributes->get('attendchain_auth_role') === 'internal_service'
            || $request->attributes->get('attendchain_role') === 'internal_service';

        $actor = $rawUser instanceof User
            ? $rawUser
            : ($isInternalService ? $this->auditFacade->resolveSystemActor() : null);

        if (! $actor instanceof User) {
            return $response;
        }

        $actingAsInternalService = ! ($rawUser instanceof User) && $isInternalService;

        try {
            $routePath = '/'.ltrim($request->path(), '/');
            $redactedInputs = $this->normalizeInputs($request->except(self::EXCLUDED_INPUT_KEYS));
            $payload = [
                'method' => $method,
                'path' => $routePath,
                'route_name' => $request->route()?->getName(),
                'status_code' => $status,
                'inputs' => $redactedInputs,
            ];

            if ($actingAsInternalService) {
                $payload['auth_mode'] = 'internal_service';
            }

            $this->auditFacade->recordAuditEvent(
                actor: $actor,
                module: $module,
                eventType: $eventType,
                action: sprintf('%s %s (HTTP %d)', $method, $routePath, $status),
                payload: $payload,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                requestId: StandardApiResponse::resolveRequestId($request),
                anchorOnBlockchain: true,
                generateAiSummary: true,
                actorRoleOverride: $actingAsInternalService ? 'internal_service' : null,
            );

            $request->attributes->set('attendchain_audit_recorded', true);
        } catch (Throwable $exception) {
            try {
                Log::warning('RecordAuditEventMiddleware failed to record audit event', [
                    'module' => $module,
                    'event_type' => $eventType,
                    'method' => $method,
                    'path' => '/'.ltrim($request->path(), '/'),
                    'status_code' => $status,
                    'user_id' => (int) $actor->id,
                    'actor_role' => $actingAsInternalService ? 'internal_service' : null,
                    'error' => $exception->getMessage(),
                ]);
            } catch (Throwable) {
                // Never fail the primary HTTP response if logging itself cannot write.
            }
        }

        return $response;
    }

    /**
     * Ensure nested request values are JSON-safe and never retain excluded secret keys.
     *
     * @param  array<mixed>  $inputs
     * @return array<mixed>
     */
    private function normalizeInputs(array $inputs): array
    {
        $normalized = [];

        foreach ($inputs as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::EXCLUDED_INPUT_KEYS, true)) {
                continue;
            }

            if ($value instanceof UploadedFile) {
                $normalized[$key] = [
                    'uploaded_file' => $value->getClientOriginalName(),
                    'size' => $value->getSize(),
                ];
            } elseif (is_array($value)) {
                $normalized[$key] = $this->normalizeInputs($value);
            } elseif (is_scalar($value) || $value === null) {
                $normalized[$key] = $value;
            } else {
                $normalized[$key] = get_debug_type($value);
            }
        }

        return $normalized;
    }
}
