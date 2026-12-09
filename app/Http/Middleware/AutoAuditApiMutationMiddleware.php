<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Global API mutation auto-audit middleware capturing successful 2xx mutations
 *              across Attendance, Leave/Replacement, Auth, and Course/Timetable endpoints without
 *              double-logging explicit audit routes or disrupting primary HTTP responses.
 */

namespace App\Http\Middleware;

use App\Models\Log as AuditLogModel;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AutoAuditApiMutationMiddleware
{
    /** @var array<int, string> */
    private const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private const MAX_REQUEST_KEYS = 25;

    /** @var array<int, string> */
    private const SENSITIVE_EXACT_KEYS = [
        'credential',
        'pin',
        'pin_code',
        'pin_hash',
        'pin_ciphertext',
        'qr_token',
        'qr_payload',
        'password',
        'password_confirmation',
        'passwd',
        'pwd',
        'token',
        'access_token',
        'refresh_token',
        'api_token',
        'api_token_hash',
        'secret',
        'authorization',
        'cookie',
        'invite_code',
        'code',
        'otp',
        'totp',
        'private_key',
        'google_sub',
        'ssn',
    ];

    /** @var array<int, string> */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'token',
        'secret',
        'credential',
        'pin_code',
        'pin_hash',
        'pin_ciphertext',
        'qr_token',
        'qr_payload',
        'invite_code',
        'private_key',
        'authorization',
        'cookie',
    ];

    /** @var array<int, string> */
    private const SAFE_RESPONSE_SUMMARY_KEYS = [
        'id',
        'record_id',
        'session_id',
        'class_session_id',
        'window_id',
        'attendance_window_id',
        'student_id',
        'leave_request_id',
        'replacement_request_id',
        'course_id',
        'course_offering_id',
        'programme_id',
        'timetable_id',
        'venue_id',
        'status',
        'state',
        'outcome',
        'method',
        'recording_method',
        'verification_status',
        'result',
        'synced',
        'changed_records',
        'updated_count',
        'added_count',
        'total_students',
        'created_count',
        'reference_code',
        'academic_level',
    ];

    /**
     * Explicit route-to-(module, event_type, action) mapping keyed by "<METHOD> <routeUri>".
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const ROUTE_AUDIT_MAP = [
        // Module 2 — Attendance Recording & Verification (13 mutation routes)
        'POST api/attendance/check-ins' => ['attendance', 'attendance.check_in', 'Student checked in to attendance session'],
        'POST api/attendance/sessions/{session}/check-ins' => ['attendance', 'attendance.session_check_in', 'Student submitted session attendance check-in'],
        'POST api/attendance/sessions/{session}/open' => ['attendance', 'attendance.session_opened', 'Tutor opened attendance session'],
        'POST api/attendance/sessions/{session}/review' => ['attendance', 'attendance.session_reviewed', 'Tutor reviewed attendance session'],
        'POST api/attendance/sessions/{session}/close' => ['attendance', 'attendance.session_closed', 'Tutor closed attendance session'],
        'POST api/attendance/sessions/{session}/finalize' => ['attendance', 'attendance.session_finalized', 'Tutor finalized attendance session'],
        'POST api/attendance/sessions/{session}/pin/regenerate' => ['attendance', 'attendance.pin_regenerated', 'Tutor regenerated attendance session PIN'],
        'POST api/attendance/sessions/{session}/manual-records' => ['attendance', 'attendance.manual_recorded', 'Tutor recorded manual student attendance'],
        'POST api/attendance/sessions/{session}/verify' => ['attendance', 'attendance.session_verified', 'Tutor bulk-verified session attendance records'],
        'POST api/attendance/records/{record}/verify' => ['attendance', 'attendance.record_verified', 'Tutor verified student attendance record'],
        'POST api/attendance/records/{record}/cancel' => ['attendance', 'attendance.record_cancelled', 'Tutor cancelled student attendance record'],
        'PATCH api/attendance/records/{record}' => ['attendance', 'attendance.record_corrected', 'Tutor corrected student attendance record'],
        'POST api/attendance/excuse-from-leave' => ['attendance', 'attendance.excused_from_leave', 'Approved leave reconciled into attendance records'],

        // Module 3 — Leave & Replacement (9 mutation routes)
        'POST api/leaves' => ['leave', 'leave.submitted', 'Student submitted leave application'],
        'POST api/leaves/{leaveRequest}/cancel' => ['leave', 'leave.cancelled', 'Leave application cancelled'],
        'POST api/leaves/{leaveRequest}/approve' => ['leave', 'leave.approved', 'Faculty Admin approved leave application'],
        'POST api/leaves/{leaveRequest}/reject' => ['leave', 'leave.rejected', 'Faculty Admin rejected leave application'],
        'PUT api/quotas/policies' => ['leave', 'leave_quota.policy_updated', 'Faculty Admin updated leave quota policy'],
        'POST api/replacements' => ['leave', 'replacement.submitted', 'Tutor submitted class replacement request'],
        'POST api/replacements/{replacementRequest}/cancel' => ['leave', 'replacement.cancelled', 'Class replacement request cancelled'],
        'POST api/replacements/{replacementRequest}/approve' => ['leave', 'replacement.approved', 'Faculty Admin approved class replacement request'],
        'POST api/replacements/{replacementRequest}/reject' => ['leave', 'replacement.rejected', 'Faculty Admin rejected class replacement request'],

        // Auth — Login Events (2 mutation routes)
        'POST api/auth/google' => ['user_management', 'user.login_google', 'User signed in with Google Identity'],
        'POST api/auth/dev-login' => ['user_management', 'user.login_dev', 'User signed in via development login'],

        // Module 1 — Course & Timetable
        'POST api/student/academic-group' => ['timetables', 'student.academic_group_updated', 'Student updated academic group enrollment'],
        'POST api/class/replacement/request' => ['timetables', 'class_replacement.requested', 'Teaching staff submitted class replacement request'],
        'POST api/class/cancellation' => ['timetables', 'class.cancelled', 'Teaching staff cancelled class session'],
        'POST api/holidays' => ['timetables', 'holiday.created', 'Admin recorded academic holiday'],
        'POST api/class/replacement/decision' => ['timetables', 'class_replacement.decided', 'Admin decided class replacement request'],
        'POST api/tutor' => ['timetables', 'tutor.created', 'Admin created tutor profile'],
        'POST api/course' => ['timetables', 'course.created', 'Admin created course and offering'],
        'POST api/programme' => ['timetables', 'programme.created', 'Admin created academic programme'],
        'POST api/programme/{programmeCode}/academic-level' => ['timetables', 'programme.academic_level_configured', 'Admin configured programme academic level and groups'],
        'POST api/programme/students' => ['timetables', 'programme.students_enrolled', 'Admin enrolled students into academic group'],
        'POST api/course/offering' => ['timetables', 'course_offering.created', 'Admin created course offering'],
        'POST api/timetable-slots/lock' => ['timetables', 'timetable_slot.lock_updated', 'Admin updated timetable slot lock'],
        'POST api/timetables/status' => ['timetables', 'timetable.status_updated', 'Admin updated timetable status'],
        'POST api/timetables/generate' => ['timetables', 'timetable.generated', 'Admin generated timetable draft'],
        'DELETE api/timetables/drafts/{draft}' => ['timetables', 'timetable.draft_deleted', 'Admin deleted timetable draft'],
        'POST api/teacher/eligibility' => ['timetables', 'tutor.eligibility_updated', 'Admin updated teacher course eligibility'],
        'POST api/tutor/eligibility' => ['timetables', 'tutor.eligibility_updated', 'Admin updated tutor course eligibility'],
        'POST api/course/assign' => ['timetables', 'course.staff_assigned', 'Admin assigned staff to course offering'],
        'POST api/class/assign' => ['timetables', 'class.staff_assigned', 'Admin assigned tutor to class'],
        'POST api/venue' => ['timetables', 'venue.created', 'Admin created venue'],
        'PUT api/venue' => ['timetables', 'venue.updated', 'Admin updated venue'],
        'POST api/venue/unavailabilities' => ['timetables', 'venue.unavailability_created', 'Admin recorded venue unavailability'],
    ];

    public function __construct(
        private readonly AuditManagementFacade $auditFacade
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->recordIfEligible($request, $response);
        } catch (Throwable $exception) {
            try {
                Log::warning('AutoAuditApiMutationMiddleware failed to record audit event', [
                    'method' => strtoupper($request->method()),
                    'path' => '/'.ltrim($request->path(), '/'),
                    'status_code' => $response->getStatusCode(),
                    'error' => $exception->getMessage(),
                ]);
            } catch (Throwable) {
                // Never disrupt the primary HTTP response even if logging fails.
            }
        }

        return $response;
    }

    private function recordIfEligible(Request $request, Response $response): void
    {
        if (! config('audit_user.auto_audit.enabled', true)) {
            return;
        }

        $method = strtoupper($request->method());
        if (! in_array($method, self::MUTATING_METHODS, true)) {
            return;
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            return;
        }

        if ($request->attributes->get('attendchain_audit_recorded') === true) {
            return;
        }

        $route = $request->route();
        if ($this->hasExplicitAuditMiddleware($route)) {
            return;
        }

        $path = ltrim($request->path(), '/');
        if ($this->isExcludedAuditPath($path)) {
            return;
        }

        $routeUri = $route instanceof Route ? ltrim((string) $route->uri(), '/') : '';
        if ($routeUri === '' || $this->isExcludedAuditPath($routeUri)) {
            return;
        }

        $mapping = self::ROUTE_AUDIT_MAP[$method.' '.$routeUri] ?? null;
        if ($mapping === null) {
            return;
        }

        if (! Schema::hasTable('logs')) {
            return;
        }

        $responseJson = $this->decodeResponseJson($response);
        [$actor, $actorRoleOverride] = $this->resolveActor($request, $routeUri, $responseJson);

        if (! $actor instanceof User) {
            return;
        }

        [$module, $eventType, $action] = $mapping;

        $payload = [
            'http_method' => $method,
            'route_uri' => $routeUri,
            'route_params' => $this->extractRouteParams($route),
            'http_status' => $status,
            'request_fields' => $this->sanitizeRequestFields($request),
            'response_summary' => $this->extractResponseSummary($responseJson),
        ];

        if ($actorRoleOverride === 'internal_service') {
            $payload['auth_mode'] = 'internal_service';
        }

        $requestId = $this->resolveUniqueRequestId($request);

        $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: $module,
            eventType: $eventType,
            action: $action,
            payload: $payload,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
            actorRoleOverride: $actorRoleOverride,
        );

        $request->attributes->set('attendchain_audit_recorded', true);
    }

    private function hasExplicitAuditMiddleware(?Route $route): bool
    {
        if (! $route instanceof Route) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if (
                $middleware === 'audit.auto'
                || str_starts_with($middleware, 'audit.auto:')
                || $middleware === RecordAuditEventMiddleware::class
                || str_starts_with($middleware, RecordAuditEventMiddleware::class.':')
            ) {
                return true;
            }
        }

        return false;
    }

    private function isExcludedAuditPath(string $path): bool
    {
        return $path === 'api/audit-logs'
            || str_starts_with($path, 'api/audit-logs/')
            || $path === 'api/users'
            || str_starts_with($path, 'api/users/');
    }

    /**
     * @param  array<string, mixed>|null  $responseJson
     * @return array{0: ?User, 1: ?string}
     */
    private function resolveActor(Request $request, string $routeUri, ?array $responseJson): array
    {
        $user = $request->user();
        if ($user instanceof User) {
            return [$user, null];
        }

        if (in_array($routeUri, ['api/auth/google', 'api/auth/dev-login'], true) && is_array($responseJson)) {
            $userId = $responseJson['data']['user']['id'] ?? $responseJson['user']['id'] ?? null;
            if (is_numeric($userId)) {
                $resolvedUser = User::query()->find((int) $userId);
                if ($resolvedUser instanceof User) {
                    return [$resolvedUser, null];
                }
            }
        }

        $isInternalService = $request->attributes->get('attendchain_internal_service') === true
            || $request->attributes->get('attendchain_auth_role') === 'internal_service'
            || $request->attributes->get('attendchain_role') === 'internal_service';

        if ($isInternalService) {
            $systemActor = $this->auditFacade->resolveSystemActor();
            if ($systemActor instanceof User) {
                return [$systemActor, 'internal_service'];
            }
        }

        return [null, null];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractRouteParams(?Route $route): array
    {
        if (! $route instanceof Route) {
            return [];
        }

        $params = [];
        foreach ($route->parameters() as $key => $value) {
            if ($value instanceof Model) {
                $params[(string) $key] = $value->getKey();
            } elseif ($value instanceof BackedEnum) {
                $params[(string) $key] = $value->value;
            } elseif (is_scalar($value) || $value === null) {
                $params[(string) $key] = $value;
            }
        }

        return $params;
    }

    /**
     * Strip uploaded files and sensitive keys while capping nested depth/key count.
     *
     * @return array<string, mixed>
     */
    private function sanitizeRequestFields(Request $request): array
    {
        $fileKeys = array_keys($request->allFiles());
        $rawInputs = $fileKeys !== [] ? $request->except($fileKeys) : $request->all();

        $cleaned = $this->filterInputArray($rawInputs, 0);

        return is_array($cleaned) ? $cleaned : [];
    }

    /**
     * @param  array<mixed>  $items
     * @return array<mixed>
     */
    private function filterInputArray(array $items, int $depth): array
    {
        if ($depth >= 3) {
            return ['_truncated_depth' => true];
        }

        $result = [];
        $count = 0;

        foreach ($items as $key => $value) {
            if (is_string($key) && $this->isSensitiveField($key)) {
                continue;
            }

            if ($value instanceof UploadedFile) {
                continue;
            }

            if ($count >= self::MAX_REQUEST_KEYS) {
                $result['_truncated_keys'] = count($items) - $count;
                break;
            }

            if (is_array($value)) {
                $result[$key] = $this->filterInputArray($value, $depth + 1);
                $count++;
            } elseif ($value instanceof BackedEnum) {
                $result[$key] = $value->value;
                $count++;
            } elseif (is_scalar($value) || $value === null) {
                $result[$key] = $value;
                $count++;
            }
        }

        return $result;
    }

    private function isSensitiveField(string $key): bool
    {
        $normalized = strtolower(trim($key));
        if ($normalized === '') {
            return false;
        }

        if (in_array($normalized, self::SENSITIVE_EXACT_KEYS, true)) {
            return true;
        }

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeResponseJson(Response $response): ?array
    {
        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);

            return is_array($data) ? $data : null;
        }

        $content = $response->getContent();
        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        $decoded = json_decode($content, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Extract only safe allowlisted summary fields from JSON responses; never retain credentials/tokens/PINs.
     *
     * @param  array<string, mixed>|null  $responseJson
     * @return array<string, mixed>
     */
    private function extractResponseSummary(?array $responseJson): array
    {
        if (! is_array($responseJson)) {
            return [];
        }

        $summary = [];
        $candidates = [$responseJson];

        foreach (['data', 'record', 'window'] as $nestedKey) {
            if (isset($responseJson[$nestedKey]) && is_array($responseJson[$nestedKey])) {
                $candidates[] = $responseJson[$nestedKey];
            }
        }

        if (isset($responseJson['data']) && is_array($responseJson['data'])) {
            foreach (['record', 'window'] as $nestedKey) {
                if (isset($responseJson['data'][$nestedKey]) && is_array($responseJson['data'][$nestedKey])) {
                    $candidates[] = $responseJson['data'][$nestedKey];
                }
            }
        }

        foreach ($candidates as $source) {
            foreach (self::SAFE_RESPONSE_SUMMARY_KEYS as $safeKey) {
                if (! array_key_exists($safeKey, $summary) && array_key_exists($safeKey, $source)) {
                    $val = $source[$safeKey];
                    if ($val instanceof BackedEnum) {
                        $val = $val->value;
                    }
                    if (is_scalar($val) || $val === null) {
                        $summary[$safeKey] = $val;
                    }
                }
            }
        }

        $authUserId = $responseJson['data']['user']['id'] ?? $responseJson['user']['id'] ?? null;
        if (is_numeric($authUserId)) {
            $summary['user_id'] = (int) $authUserId;
        }

        return $summary;
    }

    private function resolveUniqueRequestId(Request $request): ?string
    {
        $headerRequestId = $request->header('X-Request-Id');
        if (! is_string($headerRequestId)) {
            return null;
        }

        $cleaned = preg_replace('/[\x00-\x1F\x7F\r\n]+/', '', trim($headerRequestId)) ?? '';
        if ($cleaned === '') {
            return null;
        }

        $candidate = mb_substr($cleaned, 0, 64);
        if (AuditLogModel::query()->where('request_id', $candidate)->exists()) {
            return null;
        }

        return $candidate;
    }
}
