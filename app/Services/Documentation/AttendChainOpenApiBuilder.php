<?php

/**
 * Author: Chaw Chun Jia (2509815), Chen Zhi Yi (2509817), Leong Kai Sheng
 * Module: API Documentation (OpenAPI / Swagger Builder)
 * Description: Dynamically constructs an OpenAPI 3.0.3 specification covering all Modules 1, 3, 4, 5, 6 & 7
 *              REST endpoints, organized into numbered business modules with Bearer authentication.
 */

namespace App\Services\Documentation;

use App\Models\ClassReplacementRequest;
use App\Models\LeaveRequest;
use App\Models\Log;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\RequireApiAdmin;
use App\Http\Middleware\RequireApiTeachingStaff;
use App\Models\NotificationRecord;
use App\Models\ParentLinkInvitation;

class AttendChainOpenApiBuilder
{
    /**
     * Build the full OpenAPI 3.0.3 specification array.
     *
     * @return array<string, mixed>
     */
    public function build(string $serverUrl): array
    {
        $document = [
            'openapi' => '3.0.3',
            'info' => $this->buildInfo(),
            'servers' => [
                [
                    'url' => rtrim($serverUrl, '/'),
                    'description' => 'Active AttendChain API Server',
                ],
            ],
            'tags' => array_values(array_filter(config('swagger.tags', []),
                static fn ($tag) => $tag['name'] !== '12. Attendance Recording & Verification')),
            'paths' => array_merge(
                $this->buildTimetablePaths(),
                $this->buildStaffingAndVenuePaths(),
                $this->buildAnalyticsPaths(),
                $this->buildAlertPolicyPaths(),
                $this->buildParentPortalPaths(),
                $this->buildTutorContactPaths(),
                $this->buildNotificationPaths(),
                $this->buildLeaveApplicationPaths(),
                $this->buildLeaveQuotaPaths(),
                $this->buildClassReplacementPaths(),
                $this->buildBlockchainAuditPaths(),
                $this->buildUserAndParentLinkPaths(),
                AcademicApiPaths::build(),
            ),
            'components' => [
                'securitySchemes' => $this->buildSecuritySchemes(),
                'schemas' => $this->buildSchemas(),
                'responses' => $this->buildCommonResponses(),
            ],
        ];

        $document = VenueOpenApiContribution::append(AttendanceOpenApiContribution::append($document));
        $document['paths'] = $this->withPortalRoles($document['paths']);

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    private function withPortalRoles(array $paths): array
    {
        foreach (Route::getRoutes() as $route) {
            $uri = '/'.$route->uri();
            $uris = str_ends_with($uri, '/{faculty_code?}')
                ? ['/api/tutor', '/api/tutor/{faculty_code}'] : [$uri];
            $roles = ['admin', 'tutor', 'student', 'parent'];
            foreach ($route->gatherMiddleware() as $middleware) {
                if ($middleware === RequireApiAdmin::class) {
                    $roles = ['admin'];
                } elseif ($middleware === RequireApiTeachingStaff::class) {
                    $roles = ['admin', 'tutor'];
                } elseif (str_starts_with($middleware, 'attendchain.role:')) {
                    $roles = array_values(array_intersect($roles, explode(',',
                        str_replace('faculty_admin', 'admin', substr($middleware, strlen('attendchain.role:'))))));
                }
            }
            foreach ($uris as $path) {
                foreach ($route->methods() as $method) {
                    $key = strtolower($method);
                    if (isset($paths[$path][$key])) {
                        $paths[$path][$key]['x-portal-roles'] = match ($path) {
                            '/api/timetables' => ['admin', 'student', 'tutor'],
                            '/api/student/academic-group' => ['admin', 'student'],
                            '/api/users/parent-links' => $key === 'get' ? ['admin', 'student', 'parent'] : $roles,
                            '/api/users/parent-links/verify' => ['admin', 'parent'],
                            default => $roles,
                        };
                    }
                }
            }
        }

        return $paths;
    }

    private function buildInfo(): array
    {
        return [
            'title' => (string) config('swagger.title', 'AttendChain API Documentation'),
            'version' => (string) config('swagger.version', '1.0.0'),
            'description' => implode("\n\n", [
                'RESTful APIs for AttendChain academic scheduling, leave & quota management, analytics, parent monitoring portal, notification delivery, blockchain audit & AI logging, and user & parent-linking governance (organized by business module).',
                'Modules 1, 3, 4 & 5 `/api/*` JSON responses are wrapped by `ApiEnvelope` into `{ "status": <http_code>, "success": <bool>, "message": <string>, "data": <payload>, "meta": { "timestamp": ... } }`.',
                'Modules 6 (`/api/audit-logs*`) & 7 (`/api/users*`) JSON responses use `StandardApiResponseMiddleware` (`StandardApiEnvelope`): `{ "status": <http_code>, "title": <string>, "desc": <string>, "ip_addr": <string>, "timestamp": <ISO-8601 UTC>, "data": <payload> }`, echo an `X-Request-Id` correlation header (accepting `X-Request-Id` header or IFA `request_id`/`timestamp` parameters), and enforce per-endpoint rate limiting (`429 Too Many Requests` with `Retry-After`).',
                'Click **Authorize** and paste a Bearer token (no need to include the `Bearer ` prefix):',
                '- **Active JWT / Token Flow**: Sign in via `POST /api/auth/dev-login` (with `{ "email": "admin@tarc.edu.my" }` or `"parent.lim@tarc.edu.my"`) or `POST /api/auth/google`, or issue a per-user API token via `php artisan api:issue-token {user_id}`.',
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSecuritySchemes(): array
    {
        return [
            'BearerAuth' => [
                'type' => 'http',
                'scheme' => 'bearer',
                'bearerFormat' => 'Token / Sanctum / JWT',
                'description' => "Enter your Bearer token (no need to include 'Bearer ' prefix).",
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTimetablePaths(): array
    {
        $tag = '01. Timetable & Scheduling';

        return [
            '/api/timetables/generate' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Generate timetable draft for an academic term',
                    'description' => 'Runs the constraint solver for the specified `term_code` (and optional `academic_level`) and stores a new draft version. Requires an administrator bearer token.',
                    'security' => $this->bearerSecurity(),
                    'requestBody' => $this->jsonRequestBody('GenerateTimetableRequest', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Timetable draft generated', 'GenerateTimetableResponse'),
                        '409' => $this->jsonResponse('Schedule generation failed due to constraint conflicts', 'TimetableConflictResponse'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/timetables/drafts/{draft}' => [
                'delete' => [
                    'tags' => [$tag],
                    'summary' => 'Delete an unused timetable draft',
                    'description' => 'Deletes a timetable draft and its slots provided it is still in `draft` status and has no dated class sessions. Requires an administrator bearer token.',
                    'security' => $this->bearerSecurity(),
                    'parameters' => [
                        $this->pathParam('draft', 'integer', 'Timetable draft ID', 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Draft deleted successfully', 'DeleteDraftResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Draft is published or already has dated sessions', 'DeleteDraftResponse'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStaffingAndVenuePaths(): array
    {
        $tag = '02. Course Staffing & Venues';
        $sec = $this->bearerSecurity();

        return [
            '/api/course/assign' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Assign lecturer and tutor list to a course offering',
                    'description' => 'Assigns the lecturer and distributes tutorial/practical groups across the specified tutor IDs. Requires an administrator bearer token.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('CourseAssignRequest', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Teaching staff assigned across classes', 'CourseAssignResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/class/assign' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Assign a tutor to a specific teaching class group',
                    'description' => 'Reassigns tutorial/practical sections for the teaching class group. Requires an administrator bearer token.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('ClassAssignRequest', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Class tutor assigned', 'ClassAssignResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/venue' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Create a new teaching venue',
                    'description' => 'Creates a venue (`hall`, `classroom`, or `lab`) with a unique code. Requires an administrator bearer token.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('VenuePayload', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Venue created', 'VenueMutationResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
                'put' => [
                    'tags' => [$tag],
                    'summary' => 'Update an existing venue by code',
                    'description' => 'Updates `venue_type`, `capacity`, `access_type`, and optional geofence fields (`latitude`, `longitude`, `geofence_radius_meters`) for an existing venue identified by `code`. Requires an administrator bearer token.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('VenuePayload', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Venue updated', 'VenueMutationResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/venue/unavailabilities' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Schedule a dated closure for a venue',
                    'description' => 'Records a dated unavailability window (`Y-m-d H:i:s`) for a venue identified by `code`. Requires an administrator bearer token.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('VenueUnavailabilityRequest', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Venue unavailability created', 'VenueUnavailabilityResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAnalyticsPaths(): array
    {
        $tag = '03. Academic Analytics';
        $sec = $this->bearerSecurity();
        $filterParams = $this->analyticsFilterParameters(false);

        return [
            '/api/analytics/overview' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get combined academic analytics overview',
                    'description' => 'Executes one or all Analytics Strategy algorithms (`turn_up`, `low_attendance`, `leave_trends`, `all`) and returns effective policy and notification stats. Echoes `X-Request-Id` for IFA correlation. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $this->analyticsFilterParameters(true, ['turn_up', 'low_attendance', 'leave_trends', 'all'], 'all'),
                    'responses' => [
                        '200' => $this->jsonResponse('Analytics overview report', 'AnalyticsOverviewResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/analytics/filters' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get dropdown filter options for analytics',
                    'description' => 'Returns academic terms, faculties, and course offerings for dashboard filter selectors. Echoes `X-Request-Id` for IFA correlation. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Analytics filter metadata', 'AnalyticsFiltersResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/analytics/turn-up-rates' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Compute class turn-up rates across courses',
                    'description' => 'Runs `TurnUpRateStrategy` across filtered sessions. Echoes `X-Request-Id` for IFA correlation. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $filterParams,
                    'responses' => [
                        '200' => $this->jsonResponse('Turn-up rate metrics', 'AnalyticsStrategyResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/analytics/low-attendance' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Identify students below attendance or late thresholds',
                    'description' => 'Runs `LowAttendanceRiskStrategy` against active threshold policies or explicit `threshold` override. Echoes `X-Request-Id` for IFA correlation. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $filterParams,
                    'responses' => [
                        '200' => $this->jsonResponse('At-risk student list', 'AnalyticsStrategyResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/analytics/leave-replacement-trends' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Analyze student leave & class replacement trends',
                    'description' => 'Runs `LeaveReplacementTrendStrategy` summarizing approved/pending/rejected leaves and replacements. Echoes `X-Request-Id` for IFA correlation. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $filterParams,
                    'responses' => [
                        '200' => $this->jsonResponse('Leave and replacement trend report', 'AnalyticsStrategyResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/analytics/export' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Download analytics report as CSV',
                    'description' => 'Streams UTF-8 CSV data for the selected strategy (`low_attendance`, `turn_up`, `leave_trends`) with formula-injection neutralization, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store`, and `X-Request-Id` IFA correlation. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $this->analyticsFilterParameters(true, ['low_attendance', 'turn_up', 'leave_trends'], 'low_attendance'),
                    'responses' => [
                        '200' => [
                            'description' => 'Downloadable CSV file stream (`text/csv`)',
                            'content' => [
                                'text/csv' => [
                                    'schema' => ['type' => 'string', 'format' => 'binary'],
                                ],
                            ],
                        ],
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/analytics/low-attendance/notify' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Trigger low-attendance notifications to students & parents',
                    'description' => 'Evaluates at-risk students via `LowAttendanceRiskStrategy` and fires Observer-based notifications while enforcing cooldown unless `force: true`. Echoes `X-Request-Id` for IFA correlation and automatically anchors successful mutations via Module 6 `audit.auto` (`analytics` / `low_attendance_alerts_triggered`). Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('TriggerLowAttendanceAlertRequest', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Low-attendance notification summary (no new notifications created)', 'TriggerLowAttendanceResponse'),
                        '201' => $this->jsonResponse('Low-attendance notifications created and dispatched', 'TriggerLowAttendanceResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '409' => $this->jsonResponse('Conflict — verified attendance data from Module 2 is required before sending low-attendance alerts', 'ErrorMessage'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAlertPolicyPaths(): array
    {
        $tag = '04. Alert Policies';
        $sec = $this->bearerSecurity();

        return [
            '/api/analytics/policies' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List active/configured alert policies and defaults',
                    'description' => 'Returns configured term and global `AnalyticsAlertPolicy` records plus resolved effective defaults. Echoes `X-Request-Id` for IFA correlation. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Policy list and effective defaults', 'AlertPolicyListResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
                'put' => [
                    'tags' => [$tag],
                    'summary' => 'Create or update global or term-specific alert policy',
                    'description' => 'Upserts low-attendance threshold, late warning count, and alert cooldown days for `academic_term_id` (or global when `null`). Echoes `X-Request-Id` for IFA correlation and automatically anchors successful mutations via Module 6 `audit.auto` (`analytics` / `alert_policy_updated`). Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('UpdateAlertPolicyRequest', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Alert policy updated', 'AlertPolicyMutationResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/analytics/policies/effective' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Resolve effective alert policy thresholds for an academic term',
                    'description' => 'Cross-module integration and role-accessible endpoint returning the effective `min_attendance_percentage`, `late_warning_threshold`, and `alert_cooldown_days` for `academic_term_id` (falling back to global/config defaults). Consumed by Module 2 and Module 5.',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('academic_term_id', 'integer', 'Optional academic term ID for term-specific threshold resolution', false),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Effective alert policy thresholds', 'EffectiveAlertPolicyResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildParentPortalPaths(): array
    {
        $tag = '05. Parent Monitoring Portal';
        $sec = $this->bearerSecurity();

        return [
            '/api/parent/students' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List children linked to the authenticated parent',
                    'description' => 'Returns only students explicitly linked to the signed-in `parent` account. Strictly enforces parent role & BOLA boundary.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Linked student list', 'ParentStudentListResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/parent/students/{student}/overview' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get attendance, schedule, leave & alerts for a linked child',
                    'description' => 'Returns comprehensive academic monitoring data for a linked student. Accessing an unlinked student returns `403 Forbidden` via `ParentStudentPolicy`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('student', 'integer', 'Linked student ID', 1),
                        $this->queryParam('academic_term_id', 'integer', 'Optional academic term ID filter', false, 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Student monitoring overview', 'ParentStudentOverviewResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/parent/students/{student}/timetable' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Read a linked student’s published timetable by week',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('student', 'integer', 'Linked student ID'),
                        $this->queryParam('term', 'string', 'Academic term code', true),
                        $this->queryParam('week', 'integer', 'Teaching week', true),
                    ],
                    'responses' => [
                        '200' => ['description' => 'Published timetable sessions and teaching-week metadata'],
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTutorContactPaths(): array
    {
        $operation = fn (string $summary, string $result) => [
            'tags' => ['06. Notification Management'],
            'summary' => $summary,
            'security' => $this->bearerSecurity(),
            'responses' => [
                '200' => ['description' => $result],
                '401' => $this->errorRef('Unauthorized'),
                '403' => $this->errorRef('Forbidden'),
                '404' => $this->errorRef('NotFound'),
                '422' => $this->errorRef('ValidationError'),
                '429' => $this->errorRef('TooManyRequests'),
            ],
        ];
        $send = function (string $summary, array $fields = []) use ($operation): array {
            $fields += ['body' => ['type' => 'string', 'maxLength' => 2000], 'client_message_id' => ['type' => 'string', 'format' => 'uuid']];
            $write = $operation($summary, 'Previously delivered message for this client message ID');
            $write['responses']['201'] = ['description' => 'Message saved in the conversation'];
            $write['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => [
                'type' => 'object', 'properties' => $fields, 'required' => array_keys($fields),
            ]]]];

            return $write;
        };
        $id = ['type' => 'integer', 'minimum' => 1];
        $conversation = $this->pathParam('conversation', 'integer', 'Accessible conversation ID');

        return [
            '/api/tutor-contact/options' => ['get' => $operation('List the student’s assigned tutors', 'Contactable teaching classes')],
            '/api/tutor-contact/conversations' => [
                'get' => $operation('List tutor contact conversations', 'Conversations for the signed-in participant') + [
                    'parameters' => [$this->queryParam('page', 'integer', 'Conversation list page', false)],
                ],
                'post' => $send('Send the first message to an assigned tutor', ['class_id' => $id]),
            ],
            '/api/tutor-contact/conversations/{conversation}/messages' => [
                'get' => $operation('Read tutor contact messages', 'Messages for the selected conversation and older message cursor') + [
                    'parameters' => [$conversation, $this->queryParam('before', 'integer', 'Show messages before this message ID', false)],
                ],
                'post' => $send('Reply in a tutor contact conversation') + ['parameters' => [$conversation]],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildNotificationPaths(): array
    {
        $tag = '06. Notification Management';
        $sec = $this->bearerSecurity();

        return [
            '/api/notifications' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List notification inbox or admin log',
                    'description' => 'Returns paginated notifications scoped to the authenticated user (or all users when `scope=all` and role is `faculty_admin`), plus unread count. Echoes `X-Request-Id` for IFA correlation.',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('event_type', 'string', 'Filter by event type', false, null, NotificationRecord::EVENT_TYPES),
                        $this->queryParam('status', 'string', 'Filter by delivery status', false, null, NotificationRecord::STATUSES),
                        $this->queryParam('unread_only', 'boolean', 'Return only unread notifications', false, false),
                        $this->queryParam('page', 'integer', 'Page number (>= 1)', false, 1),
                        $this->queryParam('per_page', 'integer', 'Items per page (1-100)', false, 20),
                        $this->queryParam('scope', 'string', 'Scope (`mine` or `all` for faculty_admin)', false, 'mine', ['mine', 'all']),
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation ID echoed in `X-Request-Id` (max 64 chars)', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Paginated notifications and unread_count', 'NotificationIndexResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/notifications/{notification}/read' => [
                'patch' => [
                    'tags' => [$tag],
                    'summary' => 'Mark a notification as read',
                    'description' => 'Marks a single notification belonging to the authenticated recipient as read via `NotificationPolicy::markRead` (recipient-owner only; other users including `faculty_admin` receive `403 Forbidden`). Echoes `X-Request-Id` for IFA correlation.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('notification', 'integer', 'Notification record ID', 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Notification marked as read', 'NotificationSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/notifications/read-all' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Mark all unread notifications as read',
                    'description' => 'Marks all unread notifications owned by the authenticated user as read and returns the updated row count. Echoes `X-Request-Id` for IFA correlation.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('All unread notifications marked read', 'MarkAllReadResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/notifications/dispatch' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Dispatch an in-app and/or AWS SES email notification',
                    'description' => 'Sanitizes subject/body and executes Observer pipeline (`NotificationPersistenceObserver`, `AwsSesEmailObserver`, `LowAttendanceCooldownObserver`). Echoes `X-Request-Id` for IFA correlation and automatically anchors successful mutations via Module 6 `audit.auto` (`notifications` / `notification_dispatched`). Accepts `faculty_admin` or `internal_service` token.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('DispatchNotificationRequest', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Notification dispatched and persisted', 'NotificationSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '409' => $this->jsonResponse('Conflict — low-attendance alerts must be triggered via verified attendance analytics rather than direct dispatch', 'ErrorMessage'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/notifications/{notification}/retry' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Retry email delivery for a failed notification',
                    'description' => 'Re-attempts AWS SES email delivery for a notification currently in `failed` status. Echoes `X-Request-Id` for IFA correlation and automatically anchors successful mutations via Module 6 `audit.auto` (`notifications` / `notification_retried`). Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('notification', 'integer', 'Failed notification ID', 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Retry outcome with refreshed notification record', 'NotificationSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Conflict — low-attendance notifications require re-evaluating verified attendance before retrying', 'ErrorMessage'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/media/upload' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Upload a validated image or PDF to AWS S3 storage (max 10 MB)',
                    'description' => 'Accepts `multipart/form-data` uploads for images (`jpg`, `jpeg`, `png`, `webp`, `gif`) and PDF documents (`pdf`) up to **10 MB (10,240 KB)**. Enforces server-side extension allowlist, MIME type allowlist, extension-to-MIME consistency, and binary magic-byte header verification before storing under a UUID filename on the configured AWS S3 disk (`attendchain.storage.media_disk`). Folder `images` and `profile-pictures` accept images only; `pdfs` accepts PDFs only; `documents` accepts images or PDFs. Echoes `X-Request-Id` and anchors successful uploads via Module 6 `audit.auto` (`media` / `media_uploaded`). Returns a fresh 2-hour (max 7,200s) AWS SigV4 pre-signed S3 URL in `data.url` alongside `canonical_url`, `url_expires_at`, and `url_ttl_seconds` (falling back to `stream_url` on local/fake disks).',
                    'security' => $sec,
                    'requestBody' => [
                        'required' => true,
                        'content' => [
                            'multipart/form-data' => [
                                'schema' => ['$ref' => '#/components/schemas/MediaUploadRequest'],
                            ],
                        ],
                    ],
                    'responses' => [
                        '201' => $this->jsonResponse('Image or PDF validated and stored on AWS S3', 'MediaUploadResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/media/file' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Stream a stored image or PDF inline or return a 2-hour AWS S3 pre-signed URL',
                    'description' => 'Streams an uploaded image or PDF inline from AWS S3 (`X-Content-Type-Options: nosniff`, `Content-Disposition: inline`) by default (`format=stream`). Passing `?format=url` (or `?signed=1`) returns JSON (`Cache-Control: no-store`) with a fresh 2-hour (max 7,200s) AWS SigV4 pre-signed S3 URL (`expires_at`, `ttl_seconds`); passing `?redirect=1` returns a `302` redirect to the pre-signed URL when stored on S3 (falling back to inline stream on local disks). Strictly restricted to public media prefixes (`images/`, `pdfs/`, `documents/`, `profile-pictures/`); path traversal and private `leave-attachments/` access are rejected with `403 Forbidden` (leave attachments must be accessed through `GET /api/leaves/{leaveRequest}/attachment` with BOLA policy enforcement).',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('path', 'string', 'Stored relative S3 object key (e.g. `images/<uuid>.png` or `pdfs/<uuid>.pdf`)', true, 'images/550e8400-e29b-41d4-a716-446655440000.png'),
                        $this->queryParam('format', 'string', 'Response format (`stream` returns inline binary; `url` returns JSON with a 2-hour AWS S3 pre-signed URL and `Cache-Control: no-store`)', false, 'stream', ['stream', 'url']),
                        $this->queryParam('redirect', 'boolean', 'When `true`, returns a `302` redirect to the 2-hour AWS S3 pre-signed URL (falls back to inline stream on local disks)', false, false),
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'Inline binary image/PDF stream or JSON pre-signed S3 URL metadata (`format=url`)',
                            'content' => [
                                'image/*' => ['schema' => ['type' => 'string', 'format' => 'binary']],
                                'application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']],
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'status' => ['type' => 'string', 'example' => 'ok'],
                                            'data' => [
                                                'type' => 'object',
                                                'properties' => [
                                                    'disk' => ['type' => 'string', 'example' => 's3'],
                                                    'path' => ['type' => 'string', 'example' => 'images/550e8400-e29b-41d4-a716-446655440000.png'],
                                                    'url' => ['type' => 'string', 'format' => 'uri'],
                                                    'stream_url' => ['type' => 'string'],
                                                    'signed' => ['type' => 'boolean', 'example' => true],
                                                    'expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                                                    'ttl_seconds' => ['type' => 'integer', 'nullable' => true, 'example' => 7200],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        '302' => ['description' => 'Redirect to time-limited (2-hour) AWS S3 pre-signed URL when `redirect=1` is requested on S3'],
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLeaveApplicationPaths(): array
    {
        $tag = '07. Leave Applications';
        $sec = $this->bearerSecurity();

        return [
            '/api/leaves' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List student leave applications',
                    'description' => 'Returns paginated leave applications automatically scoped by caller role (`student` -> own; `parent` -> linked children; `tutor` -> courses taught; `faculty_admin` -> all).',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('status', 'string', 'Filter by application status', false, null, LeaveRequest::allowedStatuses()),
                        $this->queryParam('leave_type', 'string', 'Filter by leave category', false, null, LeaveRequest::allowedLeaveTypes()),
                        $this->queryParam('student_id', 'integer', 'Filter by student ID', false),
                        $this->queryParam('course_offering_id', 'integer', 'Filter by course offering ID', false),
                        $this->queryParam('academic_term_id', 'integer', 'Filter by academic term ID', false),
                        $this->queryParam('date_from', 'string', 'Start date filter (`YYYY-MM-DD`)', false, null, null, 'date'),
                        $this->queryParam('date_to', 'string', 'End date filter (`YYYY-MM-DD`)', false, null, null, 'date'),
                        $this->queryParam('per_page', 'integer', 'Items per page (1-100)', false, 20),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Paginated leave applications', 'LeaveRequestIndexResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Submit a student leave application',
                    'description' => 'Validates enrollment, date window, overlapping leaves, and quota balance, sanitizes inputs, and reserves `pending_days` on `LeaveQuota`. State transitions (`pending` -> `approved`/`rejected`/`cancelled`) are managed via State Pattern. Allowed roles: `student`, `faculty_admin`.',
                    'security' => $sec,
                    'requestBody' => ['required' => true, 'content' => [
                        'application/json' => ['schema' => ['$ref' => '#/components/schemas/StoreLeaveRequestPayload']],
                        'multipart/form-data' => ['schema' => ['$ref' => '#/components/schemas/StoreLeaveRequestPayload']],
                    ]],
                    'responses' => [
                        '201' => $this->jsonResponse('Leave application submitted', 'LeaveRequestSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/leaves/options' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get form options for leave submission',
                    'description' => 'Returns leave category options, enrolled course offerings, and academic terms for the authenticated student or admin.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Leave submission form options', 'LeaveFormOptionsResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                    ],
                ],
            ],
            '/api/leaves/{leaveRequest}' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get details of a specific leave application',
                    'description' => 'Returns full details and State Pattern `available_transitions` for a single leave application (`LeaveRequestPolicy` enforces BOLA boundary).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('leaveRequest', 'integer', 'Leave request ID', 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Leave application details', 'LeaveRequestSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                    ],
                ],
            ],
            '/api/leaves/{leaveRequest}/attachment' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'View, download, or obtain a pre-signed S3 URL for a supporting attachment',
                    'description' => 'Enforces `LeaveRequestPolicy::view` (strict BOLA/IDOR check) BEFORE checking storage existence or signing. Streams the uploaded supporting photo/PDF inline by default (`format=stream`). Passing `?format=url` (or `?signed=1`) returns JSON (`Cache-Control: no-store`) with a fresh 2-hour (max 7,200s) AWS SigV4 pre-signed S3 URL; passing `?redirect=1` returns a `302` redirect to the pre-signed S3 URL (falling back to inline stream on local disks).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('leaveRequest', 'integer', 'Leave request ID', 1),
                        $this->queryParam('format', 'string', 'Response format (`stream` returns inline binary; `url` returns JSON with a 2-hour AWS S3 pre-signed URL and `Cache-Control: no-store`)', false, 'stream', ['stream', 'url']),
                        $this->queryParam('redirect', 'boolean', 'When `true`, returns a `302` redirect to the 2-hour AWS S3 pre-signed URL (falls back to inline stream on local disks)', false, false),
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'Inline file stream (PDF/image/document) or JSON pre-signed S3 URL metadata (`format=url`)',
                        ],
                        '302' => ['description' => 'Redirect to time-limited (2-hour) AWS S3 pre-signed URL when `redirect=1` is requested on S3'],
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                    ],
                ],
            ],
            '/api/leaves/{leaveRequest}/approve' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Approve a pending leave application',
                    'description' => 'Transitions `pending -> approved` via State Pattern, moves `pending_days` to `used_days` on `LeaveQuota`, calls Module 2 `/api/attendance/excuse-from-leave`, and dispatches Module 5 `leave_decision` notifications to student and linked parents. Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('leaveRequest', 'integer', 'Pending leave request ID', 2),
                    ],
                    'requestBody' => $this->jsonRequestBody('ApproveOrCancelRemarksRequest', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Leave application approved', 'LeaveRequestSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Illegal state transition (request is no longer pending)', 'StateConflictErrorResponse'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/leaves/{leaveRequest}/reject' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Reject a pending leave application',
                    'description' => 'Transitions `pending -> rejected` via State Pattern, releases reserved `pending_days` on `LeaveQuota`, and dispatches `leave_decision` notifications. Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('leaveRequest', 'integer', 'Pending leave request ID', 2),
                    ],
                    'requestBody' => $this->jsonRequestBody('RejectRemarksRequest', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Leave application rejected', 'LeaveRequestSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Illegal state transition (request is no longer pending)', 'StateConflictErrorResponse'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/leaves/{leaveRequest}/cancel' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Cancel a pending leave application',
                    'description' => 'Transitions `pending -> cancelled` via State Pattern and releases reserved `pending_days` on `LeaveQuota`. Allowed roles: `student` (own request only) and `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('leaveRequest', 'integer', 'Pending leave request ID', 2),
                    ],
                    'requestBody' => $this->jsonRequestBody('ApproveOrCancelRemarksRequest', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Leave application cancelled', 'LeaveRequestSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Illegal state transition (request is no longer pending)', 'StateConflictErrorResponse'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/leaves/analytics-trends' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get live leave & replacement analytics trends (Module 4 integration)',
                    'description' => 'Aggregates Eloquent `LeaveRequest`, `LeaveQuota`, and `ClassReplacementRequest` metrics (`source: eloquent_module3`) consumed by Module 4 `CompositeLeaveDataGateway`. Allowed roles: `faculty_admin`, `internal_service`.',
                    'security' => $sec,
                    'parameters' => $this->analyticsFilterParameters(false),
                    'responses' => [
                        '200' => $this->jsonResponse('Leave and replacement analytics trends', 'LeaveAnalyticsTrendsResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/leaves/student/{student}' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get leave quota & history overview for a student (Module 5 integration)',
                    'description' => 'Returns a student\'s leave quota summary and leave request list (`source: eloquent_module3`), consumed by Module 5 Parent Portal `CompositeLeaveDataGateway`. Enforces BOLA check via `LeaveQuotaPolicy`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('student', 'integer', 'Student ID', 1),
                        $this->queryParam('academic_term_id', 'integer', 'Optional academic term ID filter', false, 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Student leave quota and request overview', 'StudentLeaveOverviewResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLeaveQuotaPaths(): array
    {
        $tag = '08. Leave Quotas & Policies';
        $sec = $this->bearerSecurity();

        return [
            '/api/quotas' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List leave quota policies and role-scoped student quota ledgers',
                    'description' => 'Returns the effective default quota policy limits and `LeaveQuota` ledgers scoped by caller role (`student` -> own; `parent` -> linked children; `tutor` / `faculty_admin` -> all).',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('academic_term_id', 'integer', 'Optional academic term ID filter', false, 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Effective default policy and quota ledgers', 'LeaveQuotaIndexResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                    ],
                ],
            ],
            '/api/quotas/students/{student}' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get detailed leave quota ledger and balance for a student',
                    'description' => 'Resolves or creates the student\'s `LeaveQuota` ledger for the term and returns quota utilization and recent requests (`LeaveQuotaPolicy` enforces BOLA check).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('student', 'integer', 'Student ID', 1),
                        $this->queryParam('academic_term_id', 'integer', 'Optional academic term ID filter', false, 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Student quota ledger and leave summary', 'StudentQuotaDetailResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                    ],
                ],
            ],
            '/api/quotas/policies' => [
                'put' => [
                    'tags' => [$tag],
                    'summary' => 'Create or update term-default or student-specific leave quota policy',
                    'description' => 'Upserts `annual_limit`, `medical_limit`, `emergency_limit`, and `carry_forward_days` for a term default (`student_id: null`) or a specific student. Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('UpsertLeaveQuotaRequestPayload', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Leave quota policy saved', 'LeaveQuotaSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClassReplacementPaths(): array
    {
        $tag = '09. Class Replacements';
        $sec = $this->bearerSecurity();

        return [
            '/api/replacements' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List tutor class-replacement requests',
                    'description' => 'Returns paginated class-replacement requests scoped by caller role (`tutor` -> own requests; `student` -> enrolled courses; `parent` -> linked children\'s courses; `faculty_admin` -> all).',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('status', 'string', 'Filter by request status', false, null, ClassReplacementRequest::allowedStatuses()),
                        $this->queryParam('tutor_id', 'integer', 'Filter by tutor ID', false),
                        $this->queryParam('teacher_id', 'integer', 'Filter by tutor ID (legacy alias)', false),
                        $this->queryParam('course_offering_id', 'integer', 'Filter by course offering ID', false),
                        $this->queryParam('proposed_venue_id', 'integer', 'Filter by proposed venue ID', false),
                        $this->queryParam('date_from', 'string', 'Proposed date from (`YYYY-MM-DD`)', false, null, null, 'date'),
                        $this->queryParam('date_to', 'string', 'Proposed date to (`YYYY-MM-DD`)', false, null, null, 'date'),
                        $this->queryParam('per_page', 'integer', 'Items per page (1-100)', false, 20),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Paginated class-replacement requests', 'ClassReplacementIndexResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Submit a tutor class-replacement request',
                    'description' => 'Validates tutor ownership of `ClassSession`, Monday–Saturday `08:00–20:00` operating hours, venue availability, and tutor timetable clashes. Lifecycle state transitions are managed via State Pattern. Allowed roles: `tutor`, `faculty_admin`.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('StoreClassReplacementRequestPayload', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Class-replacement request submitted', 'ClassReplacementSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/replacements/options' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get form options for class-replacement submission',
                    'description' => 'Returns eligible scheduled/completed `ClassSession` records for the authenticated tutor (or all classes for `faculty_admin`) and available campus venues.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Class replacement form options', 'ReplacementFormOptionsResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                    ],
                ],
            ],
            '/api/replacements/{replacementRequest}' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get details of a specific class-replacement request',
                    'description' => 'Returns full details, conflict flags, and State Pattern `available_transitions` for a class-replacement request (`ClassReplacementRequestPolicy` enforces BOLA check).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('replacementRequest', 'integer', 'Class replacement request ID', 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Class-replacement request details', 'ClassReplacementSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                    ],
                ],
            ],
            '/api/replacements/{replacementRequest}/approve' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Approve a pending class-replacement request',
                    'description' => 'Transitions `pending -> approved` via State Pattern, provisions or links the replacement `ClassSession`, and dispatches a `replacement_decision` notification to the requesting tutor. Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('replacementRequest', 'integer', 'Pending class replacement request ID', 2),
                    ],
                    'requestBody' => $this->jsonRequestBody('ApproveOrCancelRemarksRequest', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Class-replacement request approved and session provisioned', 'ClassReplacementSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Illegal state transition (request is no longer pending)', 'StateConflictErrorResponse'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/replacements/{replacementRequest}/reject' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Reject a pending class-replacement request',
                    'description' => 'Transitions `pending -> rejected` via State Pattern and notifies the requesting tutor. Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('replacementRequest', 'integer', 'Pending class replacement request ID', 2),
                    ],
                    'requestBody' => $this->jsonRequestBody('RejectRemarksRequest', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Class-replacement request rejected', 'ClassReplacementSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Illegal state transition (request is no longer pending)', 'StateConflictErrorResponse'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/replacements/{replacementRequest}/cancel' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Cancel a pending class-replacement request',
                    'description' => 'Transitions `pending -> cancelled` via State Pattern. Allowed roles: `tutor` (own request only) and `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('replacementRequest', 'integer', 'Pending class replacement request ID', 2),
                    ],
                    'requestBody' => $this->jsonRequestBody('ApproveOrCancelRemarksRequest', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Class-replacement request cancelled', 'ClassReplacementSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                        '409' => $this->jsonResponse('Illegal state transition (request is no longer pending)', 'StateConflictErrorResponse'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
        ];
    }

    /**
     * Module 6: Blockchain Audit, Logging & AI Management (Leong Kai Sheng).
     *
     * @return array<string, mixed>
     */
    private function buildBlockchainAuditPaths(): array
    {
        $tag = '10. Blockchain Audit & AI Logging';
        $sec = $this->bearerSecurity();
        $requestIdHeader = $this->headerParam(
            'X-Request-Id',
            'string',
            'Optional IFA correlation / idempotency tracking ID (max 64 chars). Auto-generated as UUID and echoed in response header if omitted.',
            false,
            'req-audit-20261205-001'
        );

        return [
            '/api/audit-logs' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List paginated blockchain-anchored audit logs',
                    'description' => 'Returns filtered, paginated audit logs with actor metadata and latest verification snapshots wrapped in `StandardApiEnvelope`. Restricted to `faculty_admin` (`AuditLogPolicy::viewAny`). Rate limit: `module6-audit-read` (60 req/min). Echoes `X-Request-Id` header.',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('module', 'string', 'Filter by source module (e.g. `users`, `attendance`, `leave`, `timetables`)', false),
                        $this->queryParam('event_type', 'string', 'Filter by event type (e.g. `user_provisioned`, `user_login`)', false),
                        $this->queryParam('verification_status', 'string', 'Filter by cryptographic verification status (`pending`, `verified`, `tampered`, `unanchored`, `failed`)', false, null, Log::VERIFICATION_STATUSES),
                        $this->queryParam('user_id', 'integer', 'Filter by actor user ID', false),
                        $this->queryParam('date_from', 'string', 'Filter logs on or after date (`YYYY-MM-DD`)', false, null, null, 'date'),
                        $this->queryParam('date_to', 'string', 'Filter logs on or before date (`YYYY-MM-DD`, >= `date_from`)', false, null, null, 'date'),
                        $this->queryParam('search', 'string', 'Full-text search across action, summary, module, event_type, request_id, and hashes', false),
                        $this->queryParam('per_page', 'integer', 'Items per page (1-100)', false, 20),
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID (fallback if `X-Request-Id` header omitted)', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Paginated blockchain-anchored audit logs (`StandardApiEnvelope`)', 'AuditLogIndexEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Record a redacted, SHA-256 chained, blockchain-anchored & AI-summarized audit log',
                    'description' => 'Sanitizes PII/secrets and prompt-injection directives via `AuditPayloadRedactor`, computes canonical SHA-256 hash chain inside a short row-locked transaction (`latestPreviousHash(lockForUpdate: true)`) via `AuditHashChainService`, anchors digest outside the DB lock through `BlockchainLedgerInterface` (Object Adapter), and summarizes via `AiLogSummarizerInterface`. Logs created with `anchor_on_blockchain: false` are stored as `unanchored` (not `tampered`). Accepts authenticated users (`faculty_admin`, `tutor`, `student`, `parent`) or `internal_service` token (requires `actor_user_id`). Enforces optional HMAC-SHA256 replay defense (`X-Audit-Signature`, `X-Audit-Timestamp`) when `ATTENDCHAIN_AUDIT_HMAC_SECRET` is configured, optional strict IFA tracking (`ATTENDCHAIN_STRICT_IFA_TRACKING=true` requires client-supplied `request_id` / `X-Request-Id` or `timestamp`, returning `422` if omitted), and idempotent `request_id` uniqueness (`409 Conflict`). Rate limit: `module6-audit-write` (20 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->headerParam(
                            'X-Audit-Signature',
                            'string',
                            'Optional HMAC-SHA256 signature (`sha256=<hex>`) over `<timestamp>.<rawBody>`, required when `ATTENDCHAIN_AUDIT_HMAC_SECRET` is configured.',
                            false
                        ),
                        $this->headerParam(
                            'X-Audit-Timestamp',
                            'string',
                            'Optional UTC ISO-8601 or Unix epoch timestamp used for HMAC replay-window validation (default 300s window).',
                            false,
                            '2026-12-05T08:00:00Z'
                        ),
                    ],
                    'requestBody' => $this->jsonRequestBody('StoreAuditLogRequestPayload', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Audit log recorded, hash-chained, anchored, and summarized (`StandardApiEnvelope`)', 'AuditLogSingleEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '409' => $this->errorRef('StandardConflict'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/stats' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get aggregated audit log KPIs and live blockchain ledger integrity',
                    'description' => 'Computes pure Eloquent aggregated KPI summary across all audit logs: total logs, counts grouped by `verification_status` (including `unanchored`), `module`, `blockchain_provider`, and `ai_summary_status`, total `AuditVerification` checks, `latest_log_at`, active blockchain/AI adapter drivers & providers, and live `ledger_integrity`. Restricted to `faculty_admin` (`AuditLogPolicy::viewAny`). Rate limit: `module6-audit-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Aggregated audit KPIs and ledger integrity snapshot (`StandardApiEnvelope`)', 'AuditStatsEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/export' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Export filtered audit logs as streamed UTF-8 CSV',
                    'description' => 'Streams up to 5,000 filtered audit log rows (`chunk = 250`) as downloadable `text/csv; charset=UTF-8` with spreadsheet CSV formula-injection neutralization (prefixes risky leading `=`, `+`, `-`, `@`, tab, or CR characters with `\'`). Supports the same query filters as `GET /api/audit-logs`. Returns `Content-Disposition: attachment`, `Cache-Control: no-store, no-cache, must-revalidate`, `X-Content-Type-Options: nosniff`, and echoed `X-Request-Id`. Restricted to `faculty_admin` (`AuditLogPolicy::export`). Rate limit: `module6-audit-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('module', 'string', 'Filter by source module (e.g. `users`, `attendance`, `leave`, `timetables`)', false),
                        $this->queryParam('event_type', 'string', 'Filter by event type (e.g. `user_provisioned`, `user_login`)', false),
                        $this->queryParam('verification_status', 'string', 'Filter by cryptographic verification status (`pending`, `verified`, `tampered`, `unanchored`, `failed`)', false, null, Log::VERIFICATION_STATUSES),
                        $this->queryParam('user_id', 'integer', 'Filter by actor user ID', false),
                        $this->queryParam('date_from', 'string', 'Filter logs on or after date (`YYYY-MM-DD`)', false, null, null, 'date'),
                        $this->queryParam('date_to', 'string', 'Filter logs on or before date (`YYYY-MM-DD`, >= `date_from`)', false, null, null, 'date'),
                        $this->queryParam('search', 'string', 'Search across action, summary, module, event_type, request_id, and hashes', false),
                        $this->queryParam('per_page', 'integer', 'Optional shared filter param (1-100; export caps total rows at 5,000)', false, 20),
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'Streamed UTF-8 CSV download (`text/csv; charset=UTF-8`, formula-injection sanitized, up to 5,000 rows)',
                            'content' => [
                                'text/csv' => [
                                    'schema' => ['type' => 'string', 'format' => 'binary'],
                                ],
                            ],
                        ],
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/verify-chain' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Verify full audit hash chain and underlying blockchain ledger integrity',
                    'description' => 'Iterates through all chained `Log` records in chronological order, recomputing SHA-256 payload digests, validating `previous_hash` links, resolving the original `BlockchainLedgerInterface` adapter per log provider (`provider_ledgers`), separating `unanchored` logs from `tampered` logs, and emitting at most ONE consolidated critical admin alert via Module 5 (`notifyAdminsOfChainAuditFailure`) if tampering or ledger failure occurs. Restricted to `faculty_admin`. Rate limit: `module6-audit-verify` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Full-chain integrity verification report (`StandardApiEnvelope`)', 'AuditChainVerificationEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/chain-health' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Probe live blockchain node connectivity and database anchoring summary',
                    'description' => 'Probes the active blockchain ledger driver (`GET /api/v1/chain/health` with SSRF allowlist validation in `http` mode, or `EmbeddedHashChainEngine::auditLedgerFile()` in `embedded` mode) and combines it with live database log counts (`total_logs`, `anchored_logs`, `unanchored_logs`, `tampered_logs`, `pending_logs`, `verified_logs`, `failed_logs`). Fail-soft when the node is offline (`reachable: false`, `status: "unreachable"`). Restricted to `faculty_admin` (`AuditLogPolicy::viewAny`). Rate limit: `module6-audit-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Live blockchain node health probe and DB anchoring summary (`StandardApiEnvelope`)', 'AuditChainHealthEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/ai/digest' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Generate an AI executive compliance digest across filtered audit logs',
                    'description' => 'Synthesizes an executive compliance summary, attendance overview, highlights, risk signals, and recommendations across up to 100 filtered audit logs (`AuditAiForensicsService::buildDigest`) with referenced immutable SHA-256 `payload_hash` and `blockchain_tx_hash` citations, strict PII/prompt-injection redaction, and deterministic rule-based fallback. Supports optional model `tier` (`fast` = `gemini-3.5-flash-lite` `MINIMAL`, `deep` = `gemma-4-31b-it` `HIGH`; defaults to `deep`). Restricted to `faculty_admin` (`AuditLogPolicy::viewAny`). Rate limit: `module6-audit-verify` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('AuditAiDigestRequestPayload', false),
                    'responses' => [
                        '200' => $this->jsonResponse('AI executive compliance digest with referenced SHA-256 and blockchain TX hashes (`StandardApiEnvelope`)', 'AuditAiDigestEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/ai/investigate' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Run AI forensic tamper and anomaly root-cause investigation',
                    'description' => 'Performs single-log plus adjacent neighbor segment verification (when `log_id` is supplied, returning `404` if missing) or a chain-wide priority scan across tampered, failed, unanchored, and behavioral anomalies (`AuditAiForensicsService::investigate`), returning `overall_severity`, `root_cause_hypotheses`, `anomalies`, `affected_chain_segment`, and `remediation_steps`. Supports optional model `tier` (`fast` = `gemini-3.5-flash-lite` `MINIMAL`, `deep` = `gemma-4-31b-it` `HIGH`; defaults to `deep`). Restricted to `faculty_admin` (`AuditLogPolicy::viewAny`). Rate limit: `module6-audit-verify` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('AuditAiInvestigateRequestPayload', false),
                    'responses' => [
                        '200' => $this->jsonResponse('AI tamper & anomaly root-cause investigation report (`StandardApiEnvelope`)', 'AuditAiInvestigateEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/ai/ask' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Ask a natural-language forensic question across redacted audit logs',
                    'description' => 'Answers a required natural-language `question` grounded strictly in filtered, redacted audit log records (`AuditAiForensicsService::ask`), returning `answer`, `confidence`, clickable hash `citations` (`log_id`, `payload_hash`, `blockchain_tx_hash`), and `limitations`. Enforces OWASP LLM01 prompt-injection defense via `AuditPayloadRedactor` sanitization and `<<<USER_QUESTION>>>` / `<<<FORENSICS_CONTEXT_JSON>>>` delimiter isolation with deterministic fallback. Supports optional model `tier` (`fast` / `deep`, defaults to `deep`) and `limit` (1-80, default 50). Restricted to `faculty_admin` (`AuditLogPolicy::viewAny`). Rate limit: `module6-audit-verify` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('AuditAiAskRequestPayload', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Grounded forensic audit Q&A answer with hash citations (`StandardApiEnvelope`)', 'AuditAiAskEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/{log}' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Inspect a single audit log entry with verification history',
                    'description' => 'Returns the full audit log record, actor profile, blockchain anchor metadata, AI summary, and ordered `AuditVerification` history wrapped in `StandardApiEnvelope`. Restricted to `faculty_admin` (`AuditLogPolicy::view`). Rate limit: `module6-audit-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('log', 'integer', 'Audit log record ID', 1),
                        $requestIdHeader,
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Audit log details with verification history (`StandardApiEnvelope`)', 'AuditLogSingleEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/{log}/verify' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Verify cryptographic hash-chain and blockchain proof for a single audit log',
                    'description' => 'Recomputes the canonical SHA-256 digest of the target `Log`, validates its `previous_hash` chain link, verifies the anchored digest against the matching per-provider `BlockchainLedgerInterface` adapter, and persists an `AuditVerification` record. Logs whose local hash-chain is intact without a `blockchain_tx_hash` are classified as `unanchored` (no false tampering alert); genuine tampering sets `tampered` and alerts active admins via Module 5. Restricted to `faculty_admin`. Rate limit: `module6-audit-verify` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('log', 'integer', 'Audit log record ID to verify', 1),
                        $requestIdHeader,
                    ],
                    'requestBody' => $this->jsonRequestBody('VerifyAuditLogRequestPayload', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Cryptographic & blockchain verification result (`StandardApiEnvelope`)', 'AuditLogVerificationEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/audit-logs/{log}/anchor' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Re-anchor an unanchored, pending, or failed audit log onto the active blockchain ledger',
                    'description' => 'Confirms the target `Log` is not already anchored and passes local SHA-256 `payload_hash` and `previous_hash` chain-link verification (`409 Conflict` if already anchored or tampered), anchors its digest via the active `BlockchainLedgerInterface` adapter (`502 Bad Gateway` if ledger unavailable), updates anchor metadata without mutating hashed fields, and persists a verified `AuditVerification` row. Restricted to `faculty_admin` (`AuditLogPolicy::anchor`). Rate limit: `module6-audit-write` (20 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('log', 'integer', 'Unanchored audit log record ID', 1),
                        $requestIdHeader,
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Audit log anchored and verified (`StandardApiEnvelope`)', 'AuditLogSingleEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '409' => $this->errorRef('StandardConflict'),
                        '429' => $this->errorRef('TooManyRequests'),
                        '502' => $this->errorRef('StandardBadGateway'),
                    ],
                ],
            ],
            '/api/audit-logs/{log}/summarize' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Regenerate AI compliance summary for an audit log',
                    'description' => 'Re-redacts payload fields and invokes the configured `AiLogSummarizerInterface` adapter (`GeminiLogSummarizerAdapter` with automatic fallback or `RuleBasedLogSummarizerAdapter`) to refresh `summarize_message` without altering any hashed immutable fields. Accepts optional `tier` (`fast` = `gemini-3.5-flash-lite` `MINIMAL` default; `deep` = `gemma-4-31b-it` `HIGH`) and returns the updated audit log along with `tier`, `ai_provider`, and `ai_summary_status`. Restricted to `faculty_admin`. Rate limit: `module6-audit-write` (20 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('log', 'integer', 'Audit log record ID', 1),
                        $requestIdHeader,
                    ],
                    'requestBody' => $this->jsonRequestBody('SummarizeAuditLogRequestPayload', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Audit log with regenerated AI summary (`StandardApiEnvelope`)', 'AuditLogSummarizeEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
        ];
    }

    /**
     * Module 7: User Module & Parent-Student Linking (Leong Kai Sheng).
     *
     * @return array<string, mixed>
     */
    private function buildUserAndParentLinkPaths(): array
    {
        $tag = '11. User Management & Parent Linking';
        $sec = $this->bearerSecurity();
        $requestIdHeader = $this->headerParam(
            'X-Request-Id',
            'string',
            'Optional IFA correlation tracking ID (max 64 chars). Auto-generated as UUID and echoed in response header if omitted.',
            false,
            'req-user-20261205-001'
        );

        return [
            '/api/users/me' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get authenticated user profile and linked relationships',
                    'description' => 'Returns the authenticated user account along with loaded role profile (`student_profile`, `tutor_profile`, `admin_profile`, or `linked_children`) wrapped in `StandardApiEnvelope`. Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'responses' => [
                        '200' => $this->jsonResponse('Authenticated user profile (`StandardApiEnvelope`)', 'UserProfileSingleEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/me/token' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Rotate or issue a one-time personal API Bearer token',
                    'description' => 'Generates a CSPRNG 64-character hex API Bearer token (`bin2hex(random_bytes(32))`), persists ONLY its SHA-256 digest in `users.api_token_hash` (immediately invalidating any prior opaque token), anchors an `api_token_rotated` audit event in Module 6 containing only the 8-char prefix (never plaintext), and returns `Cache-Control: no-store`. The `access_token` is displayed once. Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'responses' => [
                        '201' => $this->jsonResponse('One-time personal API Bearer token issued (`StandardApiEnvelope`, `Cache-Control: no-store`)', 'RotateApiTokenEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
                'delete' => [
                    'tags' => [$tag],
                    'summary' => 'Revoke active personal API Bearer token (logout)',
                    'description' => 'Clears `users.api_token_hash` to immediately revoke the authenticated user\'s opaque API Bearer token, anchors an `api_token_revoked` audit event in Module 6, and returns `Cache-Control: no-store`. Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'responses' => [
                        '200' => $this->jsonResponse('Personal API Bearer token revoked (`StandardApiEnvelope`, `Cache-Control: no-store`)', 'RevokeApiTokenEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/role' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Resolve canonical and raw role metadata for a user (inter-module & self/admin lookup)',
                    'description' => 'Resolves `canonical_role` (`faculty_admin`, `student`, `tutor`, `parent`, `guest`), `raw_role`, `status`, and profile IDs by `user_id` or `email`. Accepts `internal_service` token, `faculty_admin` (any user), or authenticated users resolving their own account (`403 Forbidden` for cross-user non-admin lookups). Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('user_id', 'integer', 'Target user ID (required when `email` is omitted)', false),
                        $this->queryParam('email', 'string', 'Target user email (required when `user_id` is omitted)', false, null, null, 'email'),
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Canonical and raw user role metadata (`StandardApiEnvelope`)', 'UserRoleResolveEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/login-audit' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Record authenticated login event, blockchain audit log & security alert',
                    'description' => 'Updates `last_login_at`, anchors a `user_login` audit event via Module 6 `AuditManagementFacade`, and dispatches a `login_alert` security notification via Module 5 `NotificationServiceClient`. Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('LoginAuditRequestPayload', false),
                    'responses' => [
                        '201' => $this->jsonResponse('Login event recorded and security alert dispatched (`StandardApiEnvelope`)', 'LoginAuditEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/parent-links' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List parent-student authorization links (role-scoped or internal service)',
                    'description' => 'Returns parent-student link records strictly scoped to the caller role (`parent` -> linked children; `student` -> linked parents & invitations; `faculty_admin` / `internal_service` -> filterable by `parent_user_id` or `student_id`, or all links). Consumed by Module 5 Parent Portal. Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('parent_user_id', 'integer', 'Optional parent user ID filter (`faculty_admin` / `internal_service`)', false),
                        $this->queryParam('student_id', 'integer', 'Optional student ID filter (`faculty_admin` / `internal_service`)', false),
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Role-scoped parent-student link listings (`StandardApiEnvelope`)', 'ParentLinksIndexEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Directly link an active parent account to a student (Admin only)',
                    'description' => 'Allows a `faculty_admin` to attach an active `parent` user account (`parent_user_id`) directly to a `student` (`student_id`) inside a row-locked transaction without an invitation code, records a `parent_link.created_by_admin` audit event in Module 6, and dispatches fail-soft confirmation notifications via Module 5. Returns `409 Conflict` if the parent and student are already linked. Restricted to `faculty_admin`. Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('DirectParentLinkRequestPayload', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Parent-student link created directly by administrator (`StandardApiEnvelope`)', 'DirectParentLinkEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '409' => $this->errorRef('StandardConflict'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/parent-links/verify' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Verify whether a parent account is actively linked to a student',
                    'description' => 'Inter-module authorization check verifying active `parent_student` relationship for `parent_user_id` and `student_id`. Accessible to `internal_service`, `faculty_admin`, or the matching `parent` (`403 Forbidden` for cross-parent checks). Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('parent_user_id', 'integer', 'Parent user ID', true, 3),
                        $this->queryParam('student_id', 'integer', 'Student ID', true, 1),
                        $this->queryParam('request_id', 'string', 'Optional IFA correlation request ID', false),
                        $this->queryParam('timestamp', 'string', 'Optional IFA ISO-8601 UTC request timestamp', false, null, null, 'date-time'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Parent-student authorization verification result (`StandardApiEnvelope`)', 'ParentLinkVerifyEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/parent-links/invitations' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List paginated parent-student link invitations (role-scoped)',
                    'description' => 'Returns paginated `ParentLinkInvitation` records strictly scoped to the authenticated caller role with effective expiry evaluation (`pending` past `expires_at` reports as `expired`): `student` sees own invitations (`403 Forbidden` if requesting another `student_id`), `parent` sees invitations bound to their email or accepted by them, and `faculty_admin` sees all invitations with optional filters (`status`, `student_id`, `parent_email`, `per_page`, `page`). Allowed roles: `student`, `parent`, `faculty_admin`. Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('status', 'string', 'Filter by invitation status (`pending`, `accepted`, `revoked`, `expired`)', false, null, ParentLinkInvitation::STATUSES),
                        $this->queryParam('student_id', 'integer', 'Filter by student ID (students may only query their own student profile)', false),
                        $this->queryParam('parent_email', 'string', 'Case-insensitive substring filter by bound parent email (max 255 chars)', false),
                        $this->queryParam('per_page', 'integer', 'Items per page (1-50)', false, 15),
                        $this->queryParam('page', 'integer', 'Page number (>= 1)', false, 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Paginated role-scoped parent-student link invitations (`StandardApiEnvelope`)', 'ParentLinkInvitationIndexEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Generate a single-use CSPRNG parent-student link invitation code',
                    'description' => 'Generates a cryptographically random invitation code (`ATT-<12 hex chars>` via `random_bytes(6)`), persists ONLY its SHA-256 hash (`code_hash`) and masked prefix, anchors a Module 6 audit event, and returns the plaintext `invite_code` once. Allowed roles: `student` (own profile only) and `faculty_admin` (requires `student_id`). Rate limit: `module7-parent-invite` (10 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('CreateParentInvitationRequestPayload', false),
                    'responses' => [
                        '201' => $this->jsonResponse('Parent link invitation created with one-time `invite_code` (`StandardApiEnvelope`)', 'CreateParentInvitationEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/parent-links/invitations/{invitation}' => [
                'delete' => [
                    'tags' => [$tag],
                    'summary' => 'Revoke a pending parent-student link invitation',
                    'description' => 'Acquires a row lock (`lockForUpdate`) inside a database transaction to transition a `pending` invitation to `revoked` and anchors a `parent_link_invitation_revoked` audit log in Module 6. Returns `409 Conflict` if already accepted or revoked, and `410 Gone` if already expired. Enforces `UserAccountPolicy::revokeParentInvitation` (`faculty_admin`, invitation creator, or target `student`). Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('invitation', 'integer', 'Parent link invitation ID', 1),
                        $requestIdHeader,
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Parent link invitation revoked (`StandardApiEnvelope`)', 'RevokeParentInvitationEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '409' => $this->errorRef('StandardConflict'),
                        '410' => $this->errorRef('StandardGone'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/parent-links/accept' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Redeem a single-use parent-student invitation code',
                    'description' => 'Hashes the submitted `invite_code` with SHA-256, acquires a row lock (`lockForUpdate`) inside a database transaction, validates pending status, expiry (`410 Gone`), and optional `parent_email` restriction (`403 Forbidden`), attaches `parent_student`, records a Module 6 blockchain audit event, and dispatches confirmation notifications via Module 5 to both parent and student. Restricted to `parent`. Rate limit: `module7-parent-invite` (10 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('AcceptParentInvitationRequestPayload', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Invitation redeemed and parent-student link established (`StandardApiEnvelope`)', 'AcceptParentInvitationEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '409' => $this->errorRef('StandardConflict'),
                        '410' => $this->errorRef('StandardGone'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/parent-links/{student}' => [
                'delete' => [
                    'tags' => [$tag],
                    'summary' => 'Revoke an active parent-student authorization link',
                    'description' => 'Detaches an active link from `parent_student` inside a transaction and anchors a `parent_link_revoked` audit log via Module 6. Allowed roles: `parent` (own link only), `student` (own profile; requires `parent_user_id`), and `faculty_admin` (requires `parent_user_id`). Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('student', 'integer', 'Student ID whose parent link is being revoked', 1),
                        $requestIdHeader,
                        $this->queryParam('parent_user_id', 'integer', 'Parent user ID to detach (required for `student` and `faculty_admin`; optional/self for `parent`)', false),
                    ],
                    'requestBody' => $this->jsonRequestBody('RevokeParentLinkRequestPayload', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Parent-student link revoked (`StandardApiEnvelope`)', 'RevokeParentLinkEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '409' => $this->errorRef('StandardConflict'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/stats' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get aggregated user account and parent-student linking statistics',
                    'description' => 'Returns summary counts across user accounts grouped by role (`admin`, `tutor`, `student`, `parent`) and lifecycle status (`active`, `pending`, `suspended`), plus Google-linked users, API-token-enabled users, logins within the last 7 days, active parent-student links, and active pending parent invitations. Restricted to `faculty_admin` (`UserAccountPolicy::viewAny`). Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'responses' => [
                        '200' => $this->jsonResponse('Aggregated user account and parent-student linking statistics (`StandardApiEnvelope`)', 'UserStatsEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/options' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get provisioning and direct-linking dropdown options',
                    'description' => 'Returns role and lifecycle status enums, Module 1 academic catalog faculties and cohorts, and active student and parent picker lists (up to 300 items each) for Create User and Direct Parent-Student Link UIs. Restricted to `faculty_admin` (`UserAccountPolicy::viewAny`). Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'responses' => [
                        '200' => $this->jsonResponse('User provisioning and linking dropdown options (`StandardApiEnvelope`)', 'UserOptionsEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/export' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Export filtered user accounts as streamed UTF-8 CSV',
                    'description' => 'Streams up to 5,000 filtered user accounts (`chunk = 250`) as downloadable `text/csv; charset=UTF-8` with spreadsheet CSV formula-injection neutralization (prefixes risky leading `=`, `+`, `-`, `@`, tab, or CR characters with `\'`). Honors `role`, `status`, and `search` filters. Returns `Content-Disposition: attachment`, `Cache-Control: no-store, no-cache, must-revalidate`, `X-Content-Type-Options: nosniff`, and echoed `X-Request-Id`. Restricted to `faculty_admin` (`UserAccountPolicy::viewAny`). Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('role', 'string', 'Filter by user role', false, null, ['admin', 'faculty_admin', 'student', 'tutor', 'parent']),
                        $this->queryParam('status', 'string', 'Filter by lifecycle status', false, null, ['pending', 'active', 'suspended']),
                        $this->queryParam('search', 'string', 'Search by user name or email (max 120 chars)', false),
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'Streamed UTF-8 CSV download (`text/csv; charset=UTF-8`, formula-injection sanitized, up to 5,000 rows)',
                            'content' => [
                                'text/csv' => [
                                    'schema' => ['type' => 'string', 'format' => 'binary'],
                                ],
                            ],
                        ],
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/bulk-status' => [
                'patch' => [
                    'tags' => [$tag],
                    'summary' => 'Bulk-update lifecycle status for multiple user accounts',
                    'description' => 'Updates account lifecycle status (`active`, `pending`, `suspended`) for 1 to 100 distinct user IDs inside a row-locked transaction (`lockForUpdate`), rejects administrator self-suspension or self-deactivation (`422 Validation Failed`), and records a consolidated `user.bulk_status_updated` blockchain audit event in Module 6. Restricted to `faculty_admin` (`UserAccountPolicy::updateStatus`). Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => $this->jsonRequestBody('BulkUpdateUserStatusRequestPayload', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Bulk user status update summary (`StandardApiEnvelope`)', 'BulkUpdateUserStatusEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List paginated user accounts with role, status, and search filters',
                    'description' => 'Returns paginated AttendChain user accounts with eagerly loaded academic profiles (`student`, `tutor`, `admin`) wrapped in `StandardApiEnvelope`. Restricted to `faculty_admin` (`UserAccountPolicy::viewAny`). Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $requestIdHeader,
                        $this->queryParam('role', 'string', 'Filter by user role', false, null, ['admin', 'faculty_admin', 'student', 'tutor', 'parent']),
                        $this->queryParam('status', 'string', 'Filter by lifecycle status', false, null, ['pending', 'active', 'suspended']),
                        $this->queryParam('search', 'string', 'Search by user name or email', false),
                        $this->queryParam('per_page', 'integer', 'Items per page (1-100)', false, 15),
                        $this->queryParam('page', 'integer', 'Page number (>= 1)', false, 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Paginated user accounts (`StandardApiEnvelope`)', 'UserIndexEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Provision a new role-based user account via Factory Method',
                    'description' => 'Validates faculty/cohort foreign references against Module 1 (`AcademicCatalogServiceClient`), provisions the `User` and role-specific profile (`Student`, `Tutor`, `Admin`, or `Parent`) via `AbstractUserAccountCreator` concrete factories with strict mass-assignment defense (`role`/`status` excluded from `User::$fillable`), and records a blockchain audit log via Module 6. Restricted to `faculty_admin`. Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [$requestIdHeader],
                    'requestBody' => [
                        'required' => true,
                        'content' => [
                            'application/json' => ['schema' => ['$ref' => '#/components/schemas/StoreUserRequestPayload']],
                            'multipart/form-data' => ['schema' => ['$ref' => '#/components/schemas/StoreUserRequestPayload']],
                        ],
                    ],
                    'responses' => [
                        '201' => $this->jsonResponse('User account and role profile provisioned (`StandardApiEnvelope`)', 'ProvisionUserEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/{user}' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Retrieve a user account profile by ID',
                    'description' => 'Returns a user account and loaded role profiles wrapped in `StandardApiEnvelope`. Enforces BOLA check via `UserAccountPolicy::view` (`faculty_admin` or the user viewing their own profile). Rate limit: `module7-user-read` (60 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('user', 'integer', 'Target user ID', 1),
                        $requestIdHeader,
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('User account profile (`StandardApiEnvelope`)', 'UserProfileSingleEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
                'patch' => [
                    'tags' => [$tag],
                    'summary' => 'Update allowed profile attributes (mass-assignment protected)',
                    'description' => 'Updates only the strict non-privileged allowlist (`name`, `profile_picture_url`) and records a before/after diff in the Module 6 blockchain audit ledger. Privileged fields (`role`, `status`, `google_sub`, `api_token_hash`) are strictly ignored. Enforces `UserAccountPolicy::update` (`faculty_admin` or self). Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('user', 'integer', 'Target user ID', 1),
                        $requestIdHeader,
                    ],
                    'requestBody' => [
                        'required' => true,
                        'content' => [
                            'application/json' => ['schema' => ['$ref' => '#/components/schemas/UpdateUserProfileRequestPayload']],
                            'multipart/form-data' => ['schema' => ['$ref' => '#/components/schemas/UpdateUserProfileRequestPayload']],
                        ],
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Updated user profile (`StandardApiEnvelope`)', 'UserProfileSingleEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
            '/api/users/{user}/status' => [
                'patch' => [
                    'tags' => [$tag],
                    'summary' => 'Update a user account lifecycle status (pending / active / suspended)',
                    'description' => 'Transitions account status (`pending`, `active`, `suspended`), blocks administrator self-suspension (`409 Conflict`), and records a `user_status_changed` blockchain audit event in Module 6. Restricted to `faculty_admin` (`UserAccountPolicy::updateStatus`). Rate limit: `module7-user-write` (15 req/min).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('user', 'integer', 'Target user ID', 2),
                        $requestIdHeader,
                    ],
                    'requestBody' => $this->jsonRequestBody('UpdateUserStatusRequestPayload', true),
                    'responses' => [
                        '200' => $this->jsonResponse('User account status updated (`StandardApiEnvelope`)', 'UserProfileSingleEnvelopeResponse'),
                        '401' => $this->errorRef('StandardUnauthorized'),
                        '403' => $this->errorRef('StandardForbidden'),
                        '404' => $this->errorRef('StandardNotFound'),
                        '409' => $this->errorRef('StandardConflict'),
                        '422' => $this->errorRef('StandardValidationError'),
                        '429' => $this->errorRef('TooManyRequests'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<int, string>|null  $strategyEnum
     * @return array<int, array<string, mixed>>
     */
    private function analyticsFilterParameters(
        bool $includeStrategy,
        ?array $strategyEnum = null,
        ?string $defaultStrategy = null
    ): array {
        $params = [];

        if ($includeStrategy) {
            $params[] = $this->queryParam(
                'strategy',
                'string',
                'Analytics strategy key',
                false,
                $defaultStrategy,
                $strategyEnum
            );
        }

        return array_merge($params, [
            $this->queryParam('academic_term_id', 'integer', 'Filter by academic term ID', false),
            $this->queryParam('faculty_id', 'integer', 'Filter by faculty ID', false),
            $this->queryParam('course_offering_id', 'integer', 'Filter by course offering ID', false),
            $this->queryParam('tutor_id', 'integer', 'Faculty admin only. Filters the report or CSV to classes taught by the selected tutor in the admin’s faculty.', false),
            $this->queryParam('date_from', 'string', 'Start date (`YYYY-MM-DD`)', false, null, null, 'date'),
            $this->queryParam('date_to', 'string', 'End date (`YYYY-MM-DD`, >= `date_from`)', false, null, null, 'date'),
            $this->queryParam('threshold', 'number', 'Optional minimum attendance percentage override (0-100)', false),
            $this->queryParam('limit', 'integer', 'Maximum rows to return (1-500)', false, 100),
            $this->queryParam('request_id', 'string', 'Optional IFA correlation ID echoed in `X-Request-Id` (max 64 chars)', false),
            $this->queryParam('timestamp', 'string', 'Optional IFA UTC request timestamp', false, null, null, 'date-time'),
        ]);
    }

    /**
     * @return array<int, array<string, array<int, string>>>
     */
    private function bearerSecurity(): array
    {
        return [['BearerAuth' => []]];
    }

    /**
     * @return array<string, mixed>
     */
    private function pathParam(string $name, string $type, string $description, mixed $example = null): array
    {
        $schema = ['type' => $type];
        if ($example !== null) {
            $schema['example'] = $example;
        }

        return [
            'name' => $name,
            'in' => 'path',
            'required' => true,
            'description' => $description,
            'schema' => $schema,
        ];
    }

    /**
     * @param  array<int, string>|null  $enum
     * @return array<string, mixed>
     */
    private function queryParam(
        string $name,
        string $type,
        string $description,
        bool $required,
        mixed $default = null,
        ?array $enum = null,
        ?string $format = null
    ): array {
        $schema = ['type' => $type];
        if ($format !== null) {
            $schema['format'] = $format;
        }
        if ($enum !== null) {
            $schema['enum'] = $enum;
        }
        if ($default !== null) {
            $schema['default'] = $default;
        }

        return [
            'name' => $name,
            'in' => 'query',
            'required' => $required,
            'description' => $description,
            'schema' => $schema,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function headerParam(
        string $name,
        string $type,
        string $description,
        bool $required = false,
        mixed $example = null
    ): array {
        $schema = ['type' => $type];
        if ($example !== null) {
            $schema['example'] = $example;
        }

        return [
            'name' => $name,
            'in' => 'header',
            'required' => $required,
            'description' => $description,
            'schema' => $schema,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonRequestBody(string $schemaName, bool $required): array
    {
        return [
            'required' => $required,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/' . $schemaName],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonResponse(string $description, string $schemaName): array
    {
        $schema = ['$ref' => '#/components/schemas/'.$schemaName];
        if (! str_contains($schemaName, 'Envelope')) {
            $schema = ['allOf' => [
                ['$ref' => '#/components/schemas/AcademicResponse'],
                ['type' => 'object', 'properties' => ['data' => $schema]],
            ]];
        }

        return [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => $schema,
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function errorRef(string $name): array
    {
        return ['$ref' => '#/components/responses/' . $name];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCommonResponses(): array
    {
        return [
            'Unauthorized' => [
                'description' => 'Missing, invalid, or expired Bearer token',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ErrorMessage'],
                        'example' => ['message' => 'Unauthenticated. Provide an active session or Bearer token.'],
                    ],
                ],
            ],
            'Forbidden' => [
                'description' => 'Authenticated user lacks required role or policy access',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ErrorMessage'],
                        'example' => ['message' => 'Forbidden. Insufficient role privileges.'],
                    ],
                ],
            ],
            'NotFound' => [
                'description' => 'Requested resource could not be found',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ErrorMessage'],
                        'example' => ['message' => 'No query results for model.'],
                    ],
                ],
            ],
            'ValidationError' => [
                'description' => 'Request input failed validation',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ValidationErrorResponse'],
                    ],
                ],
            ],
            'StandardUnauthorized' => [
                'description' => 'Missing/invalid Bearer token or HMAC audit signature verification failed (`StandardApiEnvelope`, echoes `X-Request-Id`)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardApiEnvelope'],
                        'example' => [
                            'status' => 401,
                            'title' => 'Unauthorized',
                            'desc' => 'Authentication is required to access this resource.',
                            'ip_addr' => '127.0.0.1',
                            'timestamp' => '2026-12-05T08:00:00Z',
                            'data' => null,
                        ],
                    ],
                ],
            ],
            'StandardForbidden' => [
                'description' => 'Authenticated user lacks required role or Laravel Policy object-level authorization (`StandardApiEnvelope`)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardApiEnvelope'],
                        'example' => [
                            'status' => 403,
                            'title' => 'Forbidden',
                            'desc' => 'You do not have permission to perform this action.',
                            'ip_addr' => '127.0.0.1',
                            'timestamp' => '2026-12-05T08:00:00Z',
                            'data' => null,
                        ],
                    ],
                ],
            ],
            'StandardNotFound' => [
                'description' => 'Requested resource could not be found (`StandardApiEnvelope`)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardApiEnvelope'],
                        'example' => [
                            'status' => 404,
                            'title' => 'Not Found',
                            'desc' => 'The requested resource could not be found.',
                            'ip_addr' => '127.0.0.1',
                            'timestamp' => '2026-12-05T08:00:00Z',
                            'data' => null,
                        ],
                    ],
                ],
            ],
            'StandardConflict' => [
                'description' => 'Conflict (duplicate `request_id`, already redeemed/revoked invite, or admin self-suspension rejected) (`StandardApiEnvelope`)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardApiEnvelope'],
                        'example' => [
                            'status' => 409,
                            'title' => 'Conflict',
                            'desc' => 'The request could not be completed due to a conflict.',
                            'ip_addr' => '127.0.0.1',
                            'timestamp' => '2026-12-05T08:00:00Z',
                            'data' => null,
                        ],
                    ],
                ],
            ],
            'StandardGone' => [
                'description' => 'Resource has expired (e.g., parent-student link invitation TTL elapsed) (`StandardApiEnvelope`)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardApiEnvelope'],
                        'example' => [
                            'status' => 410,
                            'title' => 'Invitation Redemption Failed',
                            'desc' => 'This invitation code has expired.',
                            'ip_addr' => '127.0.0.1',
                            'timestamp' => '2026-12-05T08:00:00Z',
                            'data' => null,
                        ],
                    ],
                ],
            ],
            'StandardValidationError' => [
                'description' => 'Request input failed FormRequest validation (`StandardApiEnvelope` with `data.errors`)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardValidationErrorResponse'],
                    ],
                ],
            ],
            'TooManyRequests' => [
                'description' => 'Per-endpoint rate limit exceeded (`429 Too Many Requests`, includes `Retry-After` and `X-Request-Id` headers)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardRateLimitErrorResponse'],
                        'example' => [
                            'status' => 429,
                            'title' => 'Too Many Requests',
                            'desc' => 'Too Many Attempts.',
                            'ip_addr' => '127.0.0.1',
                            'timestamp' => '2026-12-05T08:00:00Z',
                            'data' => ['retry_after' => 60],
                        ],
                    ],
                ],
            ],
            'StandardBadGateway' => [
                'description' => 'Upstream blockchain ledger provider failed or is unreachable (`StandardApiEnvelope`)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/StandardApiEnvelope'],
                        'example' => [
                            'status' => 502,
                            'title' => 'Blockchain Anchor Failed',
                            'desc' => 'Unable to anchor audit log onto the active blockchain ledger. Please try again later.',
                            'ip_addr' => '127.0.0.1',
                            'timestamp' => '2026-12-05T08:00:00Z',
                            'data' => ['log_id' => 1],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSchemas(): array
    {
        $defaultMinPct = (float) config('attendchain.analytics.default_min_attendance_percentage', 80.0);
        $defaultLate = (int) config('attendchain.analytics.default_late_warning_threshold', 3);
        $defaultCooldown = (int) config('attendchain.analytics.default_alert_cooldown_days', 7);

        return array_merge(
            $this->buildSharedSchemas(),
            $this->buildTimetableAndVenueSchemas(),
            $this->buildAnalyticsAndPolicySchemas($defaultMinPct, $defaultLate, $defaultCooldown),
            $this->buildParentAndNotificationSchemas(),
            $this->buildLeaveAndReplacementSchemas(),
            $this->buildModule6And7Schemas(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSharedSchemas(): array
    {
        return [
            'AcademicResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'integer'], 'success' => ['type' => 'boolean'],
                    'message' => ['type' => 'string'], 'data' => ['type' => 'object', 'nullable' => true],
                    'meta' => ['type' => 'object', 'properties' => ['timestamp' => ['type' => 'string', 'format' => 'date-time']]],
                ],
            ],
            'PortalSession' => [
                'type' => 'object',
                'properties' => [
                    'access_token' => ['type' => 'string'],
                    'token_type' => ['type' => 'string', 'example' => 'Bearer'],
                    'expires_in' => ['type' => 'integer', 'description' => 'Lifetime in seconds'],
                    'user' => ['type' => 'object', 'properties' => [
                        'id' => ['type' => 'integer'], 'name' => ['type' => 'string'],
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'role' => ['type' => 'string', 'enum' => ['admin', 'tutor', 'parent', 'student']],
                        'faculty' => ['type' => 'string', 'nullable' => true],
                        'id_number' => ['type' => 'string', 'nullable' => true],
                    ]],
                ],
            ],
            'ErrorMessage' => [
                'type' => 'object',
                'properties' => [
                    'message' => ['type' => 'string'],
                ],
            ],
            'ValidationErrorResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'nullable' => true, 'example' => 'invalid_input'],
                    'message' => ['type' => 'string', 'nullable' => true],
                    'errors' => [
                        'type' => 'object',
                        'additionalProperties' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTimetableAndVenueSchemas(): array
    {
        return [
            'GenerateTimetableRequest' => [
                'type' => 'object',
                'required' => ['term_code'],
                'properties' => [
                    'term_code' => ['type' => 'string', 'maxLength' => 30, 'example' => '2026-S1'],
                    'academic_level' => ['type' => 'string', 'maxLength' => 40, 'nullable' => true, 'example' => 'degree'],
                ],
            ],
            'GenerateTimetableResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'academic_level' => ['type' => 'string', 'nullable' => true],
                    'term_complete' => ['type' => 'boolean'],
                    'draft_id' => ['type' => 'integer'],
                    'version' => ['type' => 'integer'],
                    'required_sessions' => ['type' => 'integer'],
                    'scheduled_sessions' => ['type' => 'integer'],
                    'unscheduled_sessions' => ['type' => 'integer'],
                    'hard_constraint_violations' => ['type' => 'integer', 'example' => 0],
                    'duration_ms' => ['type' => 'integer'],
                ],
            ],
            'TimetableConflictResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'conflict'],
                    'diagnostics' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'blocked_class_id' => ['type' => 'integer', 'nullable' => true],
                    'duration_ms' => ['type' => 'integer'],
                ],
            ],
            'DeleteDraftResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'message' => ['type' => 'string', 'example' => 'Draft deleted.'],
                    'draft_id' => ['type' => 'string', 'example' => '1'],
                    'deleted_slots' => ['type' => 'integer'],
                ],
            ],
            'CourseAssignRequest' => [
                'type' => 'object',
                'required' => ['offering_code', 'tutors'],
                'properties' => [
                    'offering_code' => ['type' => 'string', 'example' => 'BMIT2013-2026-S1'],
                    'lecturer' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'example' => 1],
                    'tutors' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'example' => [2, 3]],
                ],
            ],
            'CourseAssignResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'offering_id' => ['type' => 'integer'],
                    'offering_code' => ['type' => 'string'],
                    'assignments' => ['type' => 'array', 'items' => ['type' => 'object']],
                ],
            ],
            'ClassAssignRequest' => [
                'type' => 'object',
                'required' => ['class_id', 'tutor_id'],
                'properties' => [
                    'class_id' => ['type' => 'integer', 'example' => 2],
                    'tutor_id' => ['type' => 'integer', 'minimum' => 1, 'example' => 3],
                ],
            ],
            'ClassAssignResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'class_id' => ['type' => 'integer'],
                    'tutor_id' => ['type' => 'integer'],
                    'updated_class_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                ],
            ],
            'VenuePayload' => [
                'type' => 'object',
                'required' => ['code', 'venue_type', 'capacity', 'access_type'],
                'properties' => [
                    'code' => ['type' => 'string', 'maxLength' => 30, 'example' => 'DK-ABA'],
                    'venue_type' => ['type' => 'string', 'enum' => ['hall', 'classroom', 'lab'], 'example' => 'hall'],
                    'capacity' => ['type' => 'integer', 'minimum' => 1, 'example' => 120],
                    'access_type' => ['type' => 'string', 'enum' => ['all'], 'example' => 'all'],
                    'latitude' => [
                        'type' => 'number',
                        'nullable' => true,
                        'minimum' => -90,
                        'maximum' => 90,
                        'example' => 3.2162,
                        'description' => 'Optional venue latitude in decimal degrees (WGS84) for attendance geofencing.',
                    ],
                    'longitude' => [
                        'type' => 'number',
                        'nullable' => true,
                        'minimum' => -180,
                        'maximum' => 180,
                        'example' => 101.7266,
                        'description' => 'Optional venue longitude in decimal degrees (WGS84) for attendance geofencing.',
                    ],
                    'geofence_radius_meters' => [
                        'type' => 'integer',
                        'nullable' => true,
                        'minimum' => 1,
                        'maximum' => 5000,
                        'example' => 100,
                        'description' => 'Optional attendance geofence radius in meters (1-5000).',
                    ],
                ],
            ],
            'VenueMutationResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'venue' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'example' => 1],
                            'code' => ['type' => 'string', 'maxLength' => 30, 'example' => 'DK-ABA'],
                            'venue_type' => ['type' => 'string', 'enum' => ['hall', 'classroom', 'lab'], 'example' => 'hall'],
                            'capacity' => ['type' => 'integer', 'minimum' => 1, 'example' => 120],
                            'access_type' => ['type' => 'string', 'enum' => ['all'], 'example' => 'all'],
                            'latitude' => ['type' => 'number', 'nullable' => true, 'minimum' => -90, 'maximum' => 90, 'example' => 3.2162],
                            'longitude' => ['type' => 'number', 'nullable' => true, 'minimum' => -180, 'maximum' => 180, 'example' => 101.7266],
                            'geofence_radius_meters' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'maximum' => 5000, 'example' => 100],
                            'created_at' => ['type' => 'string', 'format' => 'date-time'],
                            'updated_at' => ['type' => 'string', 'format' => 'date-time'],
                        ],
                    ],
                ],
            ],
            'VenueUnavailabilityRequest' => [
                'type' => 'object',
                'required' => ['code', 'start_at', 'end_at'],
                'properties' => [
                    'code' => ['type' => 'string', 'maxLength' => 30, 'example' => 'DK-ABA'],
                    'start_at' => ['type' => 'string', 'example' => '2026-11-20 09:00:00'],
                    'end_at' => ['type' => 'string', 'example' => '2026-11-20 12:00:00'],
                    'reason' => ['type' => 'string', 'nullable' => true, 'maxLength' => 255, 'example' => 'Convocation rehearsal'],
                ],
            ],
            'VenueUnavailabilityResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'unavailability' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'code' => ['type' => 'string'],
                            'start_at' => ['type' => 'string'],
                            'end_at' => ['type' => 'string'],
                            'reason' => ['type' => 'string', 'nullable' => true],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAnalyticsAndPolicySchemas(
        float $defaultMinPct,
        int $defaultLate,
        int $defaultCooldown
    ): array {
        return [
            'AnalyticsPolicySummary' => [
                'type' => 'object',
                'properties' => [
                    'policy_id' => ['type' => 'integer', 'nullable' => true],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true],
                    'min_attendance_percentage' => ['type' => 'number', 'format' => 'float', 'example' => $defaultMinPct],
                    'late_warning_threshold' => ['type' => 'integer', 'example' => $defaultLate],
                    'alert_cooldown_days' => ['type' => 'integer', 'example' => $defaultCooldown],
                ],
            ],
            'AnalyticsOverviewResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'filter' => ['type' => 'object'],
                            'active_policy' => ['$ref' => '#/components/schemas/AnalyticsPolicySummary'],
                            'reports' => ['type' => 'object', 'additionalProperties' => ['$ref' => '#/components/schemas/AnalyticsStrategyPayload']],
                            'notification_stats' => [
                                'type' => 'object',
                                'nullable' => true,
                                'properties' => [
                                    'total' => ['type' => 'integer'],
                                    'sent' => ['type' => 'integer'],
                                    'failed' => ['type' => 'integer'],
                                    'low_attendance_sent' => ['type' => 'integer'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'AnalyticsFiltersResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'terms' => ['type' => 'array', 'items' => ['type' => 'object']],
                            'faculties' => ['type' => 'array', 'items' => ['type' => 'object']],
                            'course_offerings' => ['type' => 'array', 'items' => ['type' => 'object']],
                        ],
                    ],
                ],
            ],
            'AnalyticsStrategyPayload' => [
                'type' => 'object',
                'properties' => [
                    'strategy' => ['type' => 'string', 'enum' => ['turn_up', 'low_attendance', 'leave_trends']],
                    'title' => ['type' => 'string'],
                    'summary' => ['type' => 'object'],
                    'rows' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'chart_data' => ['type' => 'object'],
                    'data_sources' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                    'data_status' => ['type' => 'string', 'enum' => ['available', 'empty', 'demo', 'unavailable']],
                    'chart_dimension' => ['type' => 'string', 'nullable' => true, 'enum' => ['class', 'month', 'risk_band']],
                    'generated_at' => ['type' => 'string', 'format' => 'date-time'],
                ],
            ],
            'AnalyticsStrategyResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['$ref' => '#/components/schemas/AnalyticsStrategyPayload'],
                ],
            ],
            'TriggerLowAttendanceAlertRequest' => [
                'type' => 'object',
                'properties' => [
                    'student_id' => ['type' => 'integer', 'nullable' => true],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true],
                    'force' => ['type' => 'boolean', 'default' => false],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64, 'description' => 'Optional IFA correlation ID echoed in `X-Request-Id`.'],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true, 'description' => 'Optional IFA UTC request timestamp.'],
                ],
            ],
            'TriggerLowAttendanceResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'evaluated_at_risk' => ['type' => 'integer'],
                            'notifications_created' => ['type' => 'integer'],
                            'skipped_cooldown' => ['type' => 'integer'],
                            'details' => ['type' => 'array', 'items' => ['type' => 'object']],
                        ],
                    ],
                ],
            ],
            'AlertPolicyItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true],
                    'academic_term_code' => ['type' => 'string', 'nullable' => true],
                    'min_attendance_percentage' => ['type' => 'number', 'format' => 'float', 'example' => $defaultMinPct],
                    'late_warning_threshold' => ['type' => 'integer', 'example' => $defaultLate],
                    'alert_cooldown_days' => ['type' => 'integer', 'example' => $defaultCooldown],
                    'is_active' => ['type' => 'boolean'],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'AlertPolicyListResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'effective_global_policy' => ['$ref' => '#/components/schemas/AnalyticsPolicySummary'],
                    'data' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/AlertPolicyItem'],
                    ],
                ],
            ],
            'UpdateAlertPolicyRequest' => [
                'type' => 'object',
                'required' => ['min_attendance_percentage', 'late_warning_threshold', 'alert_cooldown_days'],
                'properties' => [
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'min_attendance_percentage' => ['type' => 'number', 'minimum' => 1, 'maximum' => 100, 'example' => $defaultMinPct],
                    'late_warning_threshold' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'example' => $defaultLate],
                    'alert_cooldown_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 90, 'example' => $defaultCooldown],
                    'is_active' => ['type' => 'boolean', 'default' => true],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64, 'description' => 'Optional IFA correlation ID echoed in `X-Request-Id`.'],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true, 'description' => 'Optional IFA UTC request timestamp.'],
                ],
            ],
            'AlertPolicyMutationResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['$ref' => '#/components/schemas/AlertPolicyItem'],
                ],
            ],
            'EffectiveAlertPolicyResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['$ref' => '#/components/schemas/AnalyticsPolicySummary'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildParentAndNotificationSchemas(): array
    {
        return [
            'ParentStudentListResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id' => ['type' => 'integer'],
                                'student_number' => ['type' => 'string'],
                                'name' => ['type' => 'string'],
                                'email' => ['type' => 'string', 'format' => 'email', 'nullable' => true],
                                'programme_code' => ['type' => 'string', 'nullable' => true],
                                'faculty_code' => ['type' => 'string', 'nullable' => true],
                                'intake_code' => ['type' => 'string', 'nullable' => true],
                                'link_status' => ['type' => 'string', 'example' => 'active'],
                                'linked_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                            ],
                        ],
                    ],
                ],
            ],
            'ParentStudentOverviewResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'student' => ['type' => 'object'],
                            'policy' => ['$ref' => '#/components/schemas/AnalyticsPolicySummary'],
                            'attendance_status' => ['type' => 'string', 'enum' => ['available', 'empty', 'demo', 'unavailable']],
                            'overall_attendance_percentage' => ['type' => 'number', 'format' => 'float', 'nullable' => true],
                            'is_below_threshold' => ['type' => 'boolean', 'nullable' => true],
                            'course_attendance' => ['type' => 'array', 'items' => ['type' => 'object']],
                            'recent_sessions' => ['type' => 'array', 'items' => ['type' => 'object']],
                            'weekly_timetable' => ['type' => 'array', 'items' => ['type' => 'object']],
                            'leave_overview' => ['type' => 'object'],
                            'recent_alerts' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/NotificationItem']],
                            'link_governance' => [
                                'type' => 'object',
                                'description' => 'Module 7 parent-student link governance metadata.',
                                'properties' => [
                                    'is_linked' => ['type' => 'boolean', 'example' => true],
                                    'link_source' => ['type' => 'string', 'example' => 'parent_student'],
                                    'accepted_invitation' => [
                                        'type' => 'object',
                                        'nullable' => true,
                                        'properties' => [
                                            'id' => ['type' => 'integer'],
                                            'code_prefix' => ['type' => 'string', 'example' => 'ATT-DEMO'],
                                            'status' => ['type' => 'string', 'example' => 'accepted'],
                                            'accepted_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                                        ],
                                    ],
                                    'endpoints' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'list_links' => ['type' => 'string', 'example' => '/api/users/parent-links'],
                                            'accept_invitation' => ['type' => 'string', 'example' => '/api/users/parent-links/accept'],
                                            'revoke_link' => ['type' => 'string', 'example' => '/api/users/parent-links/1'],
                                        ],
                                    ],
                                ],
                            ],
                            'data_sources' => [
                                'type' => 'object',
                                'properties' => [
                                    'structure' => ['type' => 'string'],
                                    'attendance' => ['type' => 'string'],
                                    'leave' => ['type' => 'string'],
                                    'policy' => ['type' => 'string'],
                                    'access' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'NotificationItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'recipient_user_id' => ['type' => 'integer'],
                    'recipient_email' => ['type' => 'string', 'format' => 'email', 'example' => 'parent.lim@tarc.edu.my'],
                    'student_id' => ['type' => 'integer', 'nullable' => true],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true],
                    'leave_request_id' => ['type' => 'integer', 'nullable' => true],
                    'class_replacement_request_id' => ['type' => 'integer', 'nullable' => true],
                    'event_type' => ['type' => 'string', 'enum' => NotificationRecord::EVENT_TYPES],
                    'channel' => ['type' => 'string', 'enum' => NotificationRecord::CHANNELS],
                    'subject' => ['type' => 'string'],
                    'message' => ['type' => 'string'],
                    'metadata' => ['type' => 'object'],
                    'status' => ['type' => 'string', 'enum' => NotificationRecord::STATUSES],
                    'ses_message_id' => ['type' => 'string', 'nullable' => true],
                    'error_message' => ['type' => 'string', 'nullable' => true],
                    'sent_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'read_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'is_read' => ['type' => 'boolean'],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'NotificationIndexResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/NotificationItem'],
                    ],
                    'links' => ['type' => 'object'],
                    'meta' => ['type' => 'object'],
                    'unread_count' => ['type' => 'integer'],
                ],
            ],
            'DispatchNotificationRequest' => [
                'type' => 'object',
                'required' => ['recipient_user_id', 'event_type', 'subject', 'message'],
                'properties' => [
                    'recipient_user_id' => ['type' => 'integer', 'example' => 2],
                    'event_type' => ['type' => 'string', 'enum' => NotificationRecord::EVENT_TYPES, 'example' => NotificationRecord::EVENT_ENROLLMENT],
                    'channel' => ['type' => 'string', 'nullable' => true, 'enum' => NotificationRecord::CHANNELS, 'example' => NotificationRecord::CHANNEL_BOTH],
                    'subject' => ['type' => 'string', 'maxLength' => 255, 'example' => 'Attendance Advisory Notice'],
                    'message' => ['type' => 'string', 'maxLength' => 5000, 'example' => 'Please review your attendance standing for this week.'],
                    'student_id' => ['type' => 'integer', 'nullable' => true],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true],
                    'leave_request_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1],
                    'class_replacement_request_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1],
                    'metadata' => ['type' => 'object', 'nullable' => true],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64, 'description' => 'Optional IFA correlation ID echoed in `X-Request-Id`.'],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true, 'description' => 'Optional IFA UTC request timestamp.'],
                ],
            ],
            'NotificationSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['$ref' => '#/components/schemas/NotificationItem'],
                ],
            ],
            'MarkAllReadResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'updated_count' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
            'MediaUploadRequest' => [
                'type' => 'object',
                'required' => ['file'],
                'properties' => [
                    'file' => [
                        'type' => 'string',
                        'format' => 'binary',
                        'description' => 'Image (`jpg,jpeg,png,webp,gif`) or PDF (`pdf`) file up to 10 MB (10,240 KB).',
                    ],
                    'folder' => [
                        'type' => 'string',
                        'nullable' => true,
                        'enum' => ['images', 'pdfs', 'documents', 'profile-pictures'],
                        'description' => 'Optional S3 prefix. Defaults to `pdfs` for PDF uploads and `images` for image uploads.',
                    ],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'MediaUploadResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'message' => ['type' => 'string', 'example' => 'File uploaded to AWS S3 storage successfully.'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'disk' => ['type' => 'string', 'example' => 's3'],
                            'path' => ['type' => 'string', 'example' => 'pdfs/550e8400-e29b-41d4-a716-446655440000.pdf'],
                            'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Fresh 2-hour (max 7,200s) AWS SigV4 pre-signed S3 URL (or authenticated `stream_url` fallback on local disks)', 'example' => 'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/pdfs/550e8400-e29b-41d4-a716-446655440000.pdf?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Expires=7200'],
                            'canonical_url' => ['type' => 'string', 'format' => 'uri', 'nullable' => true, 'description' => 'Unsigned canonical S3 object URL (or fallback `stream_url`) suitable for durable persistence', 'example' => 'https://attendchain-static.s3.ap-southeast-1.amazonaws.com/pdfs/550e8400-e29b-41d4-a716-446655440000.pdf'],
                            'url_expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true, 'description' => 'UTC ISO-8601 expiry timestamp of `url` (`null` for non-S3 fallback URLs)'],
                            'url_ttl_seconds' => ['type' => 'integer', 'nullable' => true, 'description' => 'Pre-signed URL lifetime in seconds (capped at `7200` seconds / 2 hours; `null` for non-S3 fallback URLs)', 'example' => 7200],
                            'stream_url' => ['type' => 'string', 'example' => '/api/media/file?path=pdfs%2F550e8400-e29b-41d4-a716-446655440000.pdf'],
                            'original_name' => ['type' => 'string', 'example' => 'medical_certificate.pdf'],
                            'mime_type' => ['type' => 'string', 'example' => 'application/pdf'],
                            'extension' => ['type' => 'string', 'example' => 'pdf'],
                            'size_bytes' => ['type' => 'integer', 'example' => 245760],
                            'max_size_bytes' => ['type' => 'integer', 'example' => 10485760],
                            'category' => ['type' => 'string', 'enum' => ['image', 'pdf'], 'example' => 'pdf'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLeaveAndReplacementSchemas(): array
    {
        return [
            'StateConflictErrorResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'error'],
                    'message' => ['type' => 'string', 'example' => "Cannot transition request from 'approved' to another state."],
                ],
            ],
            'ApproveOrCancelRemarksRequest' => [
                'type' => 'object',
                'properties' => [
                    'review_remarks' => [
                        'type' => 'string',
                        'nullable' => true,
                        'minLength' => 3,
                        'maxLength' => 1000,
                        'example' => 'Verified supporting documentation and approved.',
                    ],
                ],
            ],
            'RejectRemarksRequest' => [
                'type' => 'object',
                'required' => ['review_remarks'],
                'properties' => [
                    'review_remarks' => [
                        'type' => 'string',
                        'minLength' => 3,
                        'maxLength' => 1000,
                        'example' => 'Please attach official endorsement letter or clinic certificate.',
                    ],
                ],
            ],
            'StoreLeaveRequestPayload' => [
                'type' => 'object',
                'required' => ['leave_type', 'start_date', 'end_date', 'reason'],
                'properties' => [
                    'student_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'class_session_id' => ['type' => 'integer', 'nullable' => true],
                    'leave_type' => [
                        'type' => 'string',
                        'enum' => LeaveRequest::allowedLeaveTypes(),
                        'example' => LeaveRequest::TYPE_MEDICAL,
                    ],
                    'start_date' => ['type' => 'string', 'format' => 'date', 'example' => '2026-12-08'],
                    'end_date' => ['type' => 'string', 'format' => 'date', 'example' => '2026-12-09'],
                    'reason' => [
                        'type' => 'string',
                        'minLength' => 5,
                        'maxLength' => 2000,
                        'example' => 'Fever and clinic consultation with MC attached.',
                    ],
                    'attachment_name' => ['type' => 'string', 'nullable' => true, 'maxLength' => 255, 'example' => 'mc_dec08.pdf'],
                    'attachment_reference' => ['type' => 'string', 'nullable' => true, 'maxLength' => 255, 'example' => 'leaves/202612/mc_dec08.pdf'],
                    'attachment' => ['type' => 'string', 'format' => 'binary', 'nullable' => true, 'description' => 'Optional uploaded file (`pdf,jpg,jpeg,png,webp,gif,doc,docx`, max 10 MB) stored on AWS S3 with server-side MIME and magic-byte validation'],
                ],
            ],
            'LeaveRequestItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'reference_code' => ['type' => 'string', 'example' => 'LV-202610-0001'],
                    'student_id' => ['type' => 'integer', 'example' => 1],
                    'student' => ['type' => 'object', 'nullable' => true],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'academic_term_code' => ['type' => 'string', 'nullable' => true, 'example' => '2026-10'],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'course' => ['type' => 'object', 'nullable' => true],
                    'class_session_id' => ['type' => 'integer', 'nullable' => true],
                    'class_session' => ['type' => 'object', 'nullable' => true],
                    'leave_type' => ['type' => 'string', 'enum' => LeaveRequest::allowedLeaveTypes()],
                    'leave_type_label' => ['type' => 'string', 'example' => 'Medical Leave'],
                    'start_date' => ['type' => 'string', 'format' => 'date', 'example' => '2026-10-13'],
                    'end_date' => ['type' => 'string', 'format' => 'date', 'example' => '2026-10-14'],
                    'total_days' => ['type' => 'integer', 'example' => 2],
                    'reason' => ['type' => 'string'],
                    'attachment_name' => ['type' => 'string', 'nullable' => true],
                    'attachment_reference' => ['type' => 'string', 'nullable' => true],
                    'has_attachment_file' => ['type' => 'boolean', 'example' => true],
                    'attachment_mime' => ['type' => 'string', 'nullable' => true, 'example' => 'image/jpeg'],
                    'attachment_url' => ['type' => 'string', 'format' => 'uri', 'nullable' => true, 'description' => 'Fresh 2-hour (max 7,200s) AWS SigV4 pre-signed S3 URL for BOLA-authorized callers (or `/api/leaves/{id}/attachment` fallback on local disks)'],
                    'attachment_url_expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true, 'description' => 'UTC ISO-8601 expiry timestamp of `attachment_url` (`null` for non-S3 fallback URLs)'],
                    'attachment_url_ttl_seconds' => ['type' => 'integer', 'nullable' => true, 'description' => 'Lifetime of `attachment_url` in seconds (capped at `7200` seconds / 2 hours; `null` for non-S3 fallback URLs)', 'example' => 7200],
                    'status' => ['type' => 'string', 'enum' => LeaveRequest::allowedStatuses()],
                    'available_transitions' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'reviewed_by_user_id' => ['type' => 'integer', 'nullable' => true],
                    'reviewer_name' => ['type' => 'string', 'nullable' => true],
                    'review_remarks' => ['type' => 'string', 'nullable' => true],
                    'reviewed_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'cancelled_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'attendance_synced_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'metadata' => ['type' => 'object'],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'LeaveRequestSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['$ref' => '#/components/schemas/LeaveRequestItem'],
                ],
            ],
            'LeaveRequestIndexResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/LeaveRequestItem'],
                    ],
                    'links' => ['type' => 'object'],
                    'meta' => ['type' => 'object'],
                ],
            ],
            'LeaveAnalyticsTrendsResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'source' => ['type' => 'string', 'example' => 'eloquent_module3'],
                    'leave_summary' => [
                        'type' => 'object',
                        'properties' => [
                            'total' => ['type' => 'integer'],
                            'approved' => ['type' => 'integer'],
                            'rejected' => ['type' => 'integer'],
                            'pending' => ['type' => 'integer'],
                            'approval_rate' => ['type' => 'number', 'format' => 'float'],
                            'avg_quota_utilization_pct' => ['type' => 'number', 'format' => 'float'],
                        ],
                    ],
                    'replacement_summary' => [
                        'type' => 'object',
                        'properties' => [
                            'total' => ['type' => 'integer'],
                            'approved' => ['type' => 'integer'],
                            'pending' => ['type' => 'integer'],
                            'approval_rate' => ['type' => 'number', 'format' => 'float'],
                        ],
                    ],
                    'monthly_trends' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'by_course' => ['type' => 'array', 'items' => ['type' => 'object']],
                ],
            ],
            'StudentLeaveOverviewResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'source' => ['type' => 'string', 'example' => 'eloquent_module3'],
                    'quota' => ['type' => 'object'],
                    'requests' => ['type' => 'array', 'items' => ['type' => 'object']],
                ],
            ],
            'LeaveQuotaItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'scope' => ['type' => 'string', 'enum' => ['term_policy', 'student_ledger'], 'example' => 'student_ledger'],
                    'student_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'student' => ['type' => 'object', 'nullable' => true],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'academic_term_code' => ['type' => 'string', 'example' => '2026-10'],
                    'annual_limit' => ['type' => 'integer', 'example' => 10],
                    'medical_limit' => ['type' => 'integer', 'example' => 14],
                    'emergency_limit' => ['type' => 'integer', 'example' => 5],
                    'carry_forward_days' => ['type' => 'integer', 'example' => 0],
                    'effective_total_limit' => ['type' => 'integer', 'example' => 10],
                    'used_days' => ['type' => 'integer', 'example' => 2],
                    'pending_days' => ['type' => 'integer', 'example' => 1],
                    'remaining_days' => ['type' => 'integer', 'example' => 7],
                    'utilization_percentage' => ['type' => 'number', 'format' => 'float', 'example' => 30.0],
                    'is_active' => ['type' => 'boolean', 'example' => true],
                    'remarks' => ['type' => 'string', 'nullable' => true],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'LeaveQuotaIndexResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'effective_default_policy' => ['type' => 'object'],
                    'data' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/LeaveQuotaItem'],
                    ],
                ],
            ],
            'LeaveQuotaSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['$ref' => '#/components/schemas/LeaveQuotaItem'],
                ],
            ],
            'StudentQuotaDetailResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'quota_ledger' => ['$ref' => '#/components/schemas/LeaveQuotaItem'],
                            'summary' => ['type' => 'object'],
                            'recent_requests' => ['type' => 'array', 'items' => ['type' => 'object']],
                        ],
                    ],
                ],
            ],
            'UpsertLeaveQuotaRequestPayload' => [
                'type' => 'object',
                'required' => ['annual_limit', 'medical_limit', 'emergency_limit'],
                'properties' => [
                    'student_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'annual_limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 60, 'example' => 12],
                    'medical_limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 90, 'example' => 16],
                    'emergency_limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'example' => 6],
                    'carry_forward_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 30, 'default' => 0, 'example' => 2],
                    'is_active' => ['type' => 'boolean', 'default' => true],
                    'remarks' => ['type' => 'string', 'nullable' => true, 'maxLength' => 255, 'example' => 'Extended allowance for university athlete'],
                ],
            ],
            'StoreClassReplacementRequestPayload' => [
                'type' => 'object',
                'required' => ['class_session_id', 'proposed_date', 'proposed_start_time', 'proposed_end_time', 'reason'],
                'properties' => [
                    'class_session_id' => ['type' => 'integer', 'example' => 1],
                    'tutor_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'teacher_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'proposed_venue_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'proposed_date' => ['type' => 'string', 'format' => 'date', 'example' => '2026-12-12'],
                    'proposed_start_time' => ['type' => 'string', 'example' => '09:00'],
                    'proposed_end_time' => ['type' => 'string', 'example' => '11:00'],
                    'reason' => [
                        'type' => 'string',
                        'minLength' => 5,
                        'maxLength' => 2000,
                        'example' => 'Rescheduling practical due to external accreditation panel meeting.',
                    ],
                    'strict_conflict_check' => ['type' => 'boolean', 'default' => false],
                ],
            ],
            'ClassReplacementItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'reference_code' => ['type' => 'string', 'example' => 'CR-202610-0001'],
                    'class_session_id' => ['type' => 'integer', 'example' => 1],
                    'original_session' => ['type' => 'object', 'nullable' => true],
                    'replacement_session_id' => ['type' => 'integer', 'nullable' => true],
                    'replacement_session' => ['type' => 'object', 'nullable' => true],
                    'tutor_id' => ['type' => 'integer', 'example' => 1],
                    'teacher_id' => ['type' => 'integer', 'example' => 1],
                    'tutor' => ['type' => 'object', 'nullable' => true],
                    'teacher' => ['type' => 'object', 'nullable' => true],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'course' => ['type' => 'object', 'nullable' => true],
                    'proposed_venue_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'proposed_venue' => ['type' => 'object', 'nullable' => true],
                    'proposed_date' => ['type' => 'string', 'format' => 'date', 'example' => '2026-10-31'],
                    'proposed_start_time' => ['type' => 'string', 'example' => '10:00:00'],
                    'proposed_end_time' => ['type' => 'string', 'example' => '12:00:00'],
                    'reason' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ClassReplacementRequest::allowedStatuses()],
                    'available_transitions' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'has_venue_conflict' => ['type' => 'boolean'],
                    'has_tutor_conflict' => ['type' => 'boolean'],
                    'reviewed_by_user_id' => ['type' => 'integer', 'nullable' => true],
                    'reviewer_name' => ['type' => 'string', 'nullable' => true],
                    'review_remarks' => ['type' => 'string', 'nullable' => true],
                    'reviewed_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'cancelled_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'metadata' => ['type' => 'object'],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'ClassReplacementSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['$ref' => '#/components/schemas/ClassReplacementItem'],
                ],
            ],
            'ClassReplacementIndexResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/ClassReplacementItem'],
                    ],
                    'links' => ['type' => 'object'],
                    'meta' => ['type' => 'object'],
                ],
            ],
            'LeaveFormOptionsResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['type' => 'object'],
                ],
            ],
            'ReplacementFormOptionsResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'ok'],
                    'data' => ['type' => 'object'],
                ],
            ],
        ];
    }

    /**
     * Module 6 & Module 7 schemas wrapped in StandardApiEnvelope (Leong Kai Sheng).
     *
     * @return array<string, mixed>
     */
    private function buildModule6And7Schemas(): array
    {
        return [
            'StandardApiEnvelope' => [
                'type' => 'object',
                'required' => ['status', 'title', 'desc', 'ip_addr', 'timestamp', 'data'],
                'description' => 'Unified Module 6 & 7 response envelope produced by StandardApiResponse / StandardApiResponseMiddleware with echoed X-Request-Id header.',
                'properties' => [
                    'status' => ['type' => 'integer', 'example' => 200],
                    'title' => ['type' => 'string', 'example' => 'Request Successful'],
                    'desc' => ['type' => 'string', 'example' => 'The request completed successfully.'],
                    'ip_addr' => ['type' => 'string', 'example' => '127.0.0.1'],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'example' => '2026-12-05T08:00:00Z'],
                    'data' => ['nullable' => true],
                ],
            ],
            'StandardValidationErrorResponse' => $this->standardEnvelopeSchema(
                422,
                'Validation Failed',
                'The provided input failed validation.',
                [
                    'type' => 'object',
                    'properties' => [
                        'errors' => [
                            'type' => 'object',
                            'additionalProperties' => [
                                'type' => 'array',
                                'items' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ]
            ),
            'StandardRateLimitErrorResponse' => $this->standardEnvelopeSchema(
                429,
                'Too Many Requests',
                'Rate limit exceeded. Please wait before retrying.',
                [
                    'type' => 'object',
                    'properties' => [
                        'retry_after' => ['type' => 'integer', 'example' => 60],
                    ],
                ]
            ),
            'StandardPaginationMeta' => [
                'type' => 'object',
                'properties' => [
                    'current_page' => ['type' => 'integer', 'example' => 1],
                    'per_page' => ['type' => 'integer', 'example' => 20],
                    'total' => ['type' => 'integer', 'example' => 5],
                    'last_page' => ['type' => 'integer', 'example' => 1],
                ],
            ],

            // --- Module 6: Blockchain Audit, Logging & AI Management ---
            'StoreAuditLogRequestPayload' => [
                'type' => 'object',
                'required' => ['module', 'event_type', 'action'],
                'properties' => [
                    'actor_user_id' => ['type' => 'integer', 'nullable' => true, 'description' => 'Required when authenticated with `internal_service` token; optional for `faculty_admin` attribution.', 'example' => 1],
                    'module' => ['type' => 'string', 'maxLength' => 60, 'example' => 'attendance'],
                    'event_type' => ['type' => 'string', 'maxLength' => 80, 'example' => 'attendance_recorded'],
                    'action' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 500, 'example' => 'Finalized attendance for BMIT3173-202610 class P1 at DK-B204'],
                    'payload' => [
                        'type' => 'object',
                        'nullable' => true,
                        'description' => 'Structured event payload (automatically redacted for secrets/PII and prompt-injection directives by `AuditPayloadRedactor`).',
                        'example' => ['offering_code' => 'BMIT3173-202610', 'present_count' => 28, 'absent_count' => 2],
                    ],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64, 'description' => 'IFA idempotency & correlation ID (duplicate returns 409 Conflict). When `ATTENDCHAIN_STRICT_IFA_TRACKING=true`, clients must supply `request_id` (or `X-Request-Id` header) or `timestamp` (else 422).', 'example' => 'req-audit-20261205-001'],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'maxLength' => 40, 'format' => 'date-time', 'description' => 'IFA UTC request timestamp (also used for HMAC replay window when X-Audit-Timestamp omitted, and satisfies `ATTENDCHAIN_STRICT_IFA_TRACKING=true`).', 'example' => '2026-12-05T08:00:00Z'],
                    'anchor_on_blockchain' => ['type' => 'boolean', 'default' => true, 'description' => 'When `false`, persists the hash-chained log with `verification_status = unanchored` (eligible for later anchoring via `POST /api/audit-logs/{log}/anchor`).', 'example' => true],
                    'generate_ai_summary' => ['type' => 'boolean', 'default' => true, 'example' => true],
                ],
            ],
            'VerifyAuditLogRequestPayload' => [
                'type' => 'object',
                'properties' => [
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64, 'example' => 'req-verify-20261205-001'],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'maxLength' => 40, 'format' => 'date-time', 'example' => '2026-12-05T08:05:00Z'],
                    'reason' => ['type' => 'string', 'nullable' => true, 'maxLength' => 255, 'example' => 'Scheduled semester compliance audit check'],
                ],
            ],
            'AuditActorSummary' => [
                'type' => 'object',
                'nullable' => true,
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'name' => ['type' => 'string', 'example' => 'Dr. Siti Faculty Admin'],
                    'email' => ['type' => 'string', 'format' => 'email', 'example' => 'admin@tarc.edu.my'],
                    'role' => ['type' => 'string', 'nullable' => true, 'example' => 'admin'],
                    'status' => ['type' => 'string', 'nullable' => true, 'example' => 'active'],
                ],
            ],
            'AuditVerificationItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'log_id' => ['type' => 'integer', 'example' => 1],
                    'verified_by_user_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'verified_by' => [
                        'type' => 'object',
                        'nullable' => true,
                        'properties' => [
                            'id' => ['type' => 'integer', 'example' => 1],
                            'name' => ['type' => 'string', 'example' => 'Dr. Siti Faculty Admin'],
                            'email' => ['type' => 'string', 'format' => 'email', 'example' => 'admin@tarc.edu.my'],
                        ],
                    ],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'example' => 'req-verify-20261205-001'],
                    'computed_hash' => ['type' => 'string', 'example' => 'a3f1d8c2e4b6a8f0123456789abcdef0123456789abcdef0123456789abcdef0'],
                    'blockchain_hash' => ['type' => 'string', 'nullable' => true, 'example' => 'b7e2c9d1a5f4b3c210987654321fedcba0987654321fedcba0987654321fedcb'],
                    'previous_hash_valid' => ['type' => 'boolean', 'example' => true],
                    'blockchain_match' => ['type' => 'boolean', 'example' => true],
                    'is_valid' => ['type' => 'boolean', 'example' => true],
                    'discrepancy_reason' => ['type' => 'string', 'nullable' => true, 'example' => null],
                    'provider' => ['type' => 'string', 'example' => 'local_blockchain_api'],
                    'verified_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'AuditLogItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'user_id' => ['type' => 'integer', 'example' => 1],
                    'actor' => ['$ref' => '#/components/schemas/AuditActorSummary'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'example' => 'm6-seed-0001'],
                    'module' => ['type' => 'string', 'example' => 'users'],
                    'event_type' => ['type' => 'string', 'example' => 'user_provisioned'],
                    'actor_role' => ['type' => 'string', 'nullable' => true, 'example' => 'faculty_admin'],
                    'action' => ['type' => 'string', 'example' => 'Provisioned active tutor account for tutor.ong@tarc.edu.my (STF-1042)'],
                    'action_payload' => ['type' => 'object'],
                    'summarize_message' => ['type' => 'string', 'example' => 'Faculty Admin Dr. Siti provisioned an active tutor profile for Mr. Ong Wei Ming (STF-1042) under FOCS.'],
                    'ip' => ['type' => 'string', 'example' => '127.0.0.1'],
                    'ua' => ['type' => 'string', 'example' => 'AttendChain-Seeder/1.0 (FacultyAdminPortal)'],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'payload_hash' => ['type' => 'string', 'nullable' => true],
                    'previous_hash' => ['type' => 'string', 'nullable' => true],
                    'blockchain_tx_hash' => ['type' => 'string', 'nullable' => true],
                    'blockchain_block_index' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    'blockchain_provider' => ['type' => 'string', 'nullable' => true, 'example' => 'embedded_hash_chain'],
                    'verification_status' => ['type' => 'string', 'enum' => Log::VERIFICATION_STATUSES, 'example' => Log::VERIFICATION_VERIFIED],
                    'verified_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'ai_provider' => ['type' => 'string', 'nullable' => true, 'example' => 'rule_based'],
                    'ai_summary_status' => ['type' => 'string', 'enum' => Log::AI_SUMMARY_STATUSES, 'example' => Log::AI_STATUS_GENERATED],
                    'latest_verification' => ['$ref' => '#/components/schemas/AuditVerificationItem'],
                    'verifications' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/AuditVerificationItem'],
                    ],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'AuditLogSingleEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit Log Retrieved',
                'Audit event processed successfully.',
                ['$ref' => '#/components/schemas/AuditLogItem']
            ),
            'AuditLogIndexEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit Logs Retrieved',
                'Paginated blockchain-anchored audit logs retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'items' => [
                            'type' => 'array',
                            'items' => ['$ref' => '#/components/schemas/AuditLogItem'],
                        ],
                        'pagination' => ['$ref' => '#/components/schemas/StandardPaginationMeta'],
                    ],
                ]
            ),
            'AuditLogVerificationEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit Log Verified',
                'Audit log passed hash-chain and blockchain proof verification.',
                [
                    'type' => 'object',
                    'properties' => [
                        'is_valid' => ['type' => 'boolean', 'example' => true],
                        'verification' => ['$ref' => '#/components/schemas/AuditVerificationItem'],
                        'audit_log' => ['$ref' => '#/components/schemas/AuditLogItem'],
                    ],
                ]
            ),
            'LedgerIntegritySummary' => [
                'type' => 'object',
                'properties' => [
                    'valid' => ['type' => 'boolean', 'example' => true],
                    'block_count' => ['type' => 'integer', 'example' => 6],
                    'head_hash' => ['type' => 'string', 'nullable' => true],
                    'broken_indices' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    'errors' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'provider' => ['type' => 'string', 'example' => 'embedded_hash_chain'],
                ],
            ],
            'AuditStatsEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit Statistics Retrieved',
                'Aggregated blockchain audit log and ledger integrity statistics retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'total_logs' => ['type' => 'integer', 'example' => 5],
                        'by_verification_status' => [
                            'type' => 'object',
                            'properties' => [
                                'verified' => ['type' => 'integer', 'example' => 5],
                                'tampered' => ['type' => 'integer', 'example' => 0],
                                'unanchored' => ['type' => 'integer', 'example' => 0],
                                'pending' => ['type' => 'integer', 'example' => 0],
                                'failed' => ['type' => 'integer', 'example' => 0],
                            ],
                        ],
                        'by_module' => [
                            'type' => 'object',
                            'additionalProperties' => ['type' => 'integer'],
                            'example' => ['attendance' => 1, 'leave' => 1, 'timetables' => 1, 'users' => 2],
                        ],
                        'by_blockchain_provider' => [
                            'type' => 'object',
                            'additionalProperties' => ['type' => 'integer'],
                            'example' => ['embedded_hash_chain' => 5],
                        ],
                        'by_ai_summary_status' => [
                            'type' => 'object',
                            'properties' => [
                                'generated' => ['type' => 'integer', 'example' => 5],
                                'fallback' => ['type' => 'integer', 'example' => 0],
                                'pending' => ['type' => 'integer', 'example' => 0],
                                'failed' => ['type' => 'integer', 'example' => 0],
                            ],
                        ],
                        'total_verifications' => ['type' => 'integer', 'example' => 5],
                        'latest_log_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'active_blockchain_driver' => ['type' => 'string', 'example' => 'embedded'],
                        'active_blockchain_provider' => ['type' => 'string', 'example' => 'embedded_hash_chain'],
                        'active_ai_driver' => ['type' => 'string', 'example' => 'rule_based'],
                        'active_ai_provider' => ['type' => 'string', 'example' => 'rule_based'],
                        'ledger_integrity' => ['$ref' => '#/components/schemas/LedgerIntegritySummary'],
                    ],
                ]
            ),
            'AuditChainVerificationEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit Chain Verified',
                'All chained audit log records and blockchain ledger blocks passed integrity checks.',
                [
                    'type' => 'object',
                    'properties' => [
                        'is_valid' => ['type' => 'boolean', 'example' => true],
                        'total_logs_checked' => ['type' => 'integer', 'example' => 5],
                        'valid_logs_count' => ['type' => 'integer', 'example' => 5],
                        'tampered_logs_count' => ['type' => 'integer', 'example' => 0],
                        'tampered_log_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'unanchored_logs_count' => ['type' => 'integer', 'example' => 0],
                        'unanchored_log_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'ledger_integrity' => ['$ref' => '#/components/schemas/LedgerIntegritySummary'],
                        'provider_ledgers' => [
                            'type' => 'object',
                            'description' => 'Integrity validation results keyed by blockchain provider name for every ledger referenced by anchored logs.',
                            'additionalProperties' => ['$ref' => '#/components/schemas/LedgerIntegritySummary'],
                        ],
                        'verified_at' => ['type' => 'string', 'format' => 'date-time'],
                        'request_id' => ['type' => 'string', 'example' => 'req-chain-audit-001'],
                    ],
                ]
            ),
            'AuditChainHealthEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Blockchain Health Retrieved',
                'Blockchain ledger health probe and audit summary retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'driver' => ['type' => 'string', 'enum' => ['http', 'embedded'], 'example' => 'http'],
                        'provider' => ['type' => 'string', 'example' => 'local_blockchain_api'],
                        'base_url' => ['type' => 'string', 'nullable' => true, 'example' => 'http://127.0.0.1:8545'],
                        'allowed_hosts' => ['type' => 'array', 'items' => ['type' => 'string'], 'example' => ['127.0.0.1', 'localhost']],
                        'reachable' => ['type' => 'boolean', 'example' => true],
                        'status' => ['type' => 'string', 'enum' => ['healthy', 'degraded', 'unreachable'], 'example' => 'healthy'],
                        'service' => ['type' => 'string', 'nullable' => true, 'example' => 'attendchain-local-blockchain'],
                        'ledger_exists' => ['type' => 'boolean', 'nullable' => true, 'example' => true],
                        'block_count' => ['type' => 'integer', 'nullable' => true, 'example' => 12],
                        'head_hash' => ['type' => 'string', 'nullable' => true],
                        'chain_valid' => ['type' => 'boolean', 'nullable' => true, 'example' => true],
                        'latency_ms' => ['type' => 'integer', 'example' => 4],
                        'error' => ['type' => 'string', 'nullable' => true, 'example' => null],
                        'db_summary' => [
                            'type' => 'object',
                            'properties' => [
                                'total_logs' => ['type' => 'integer', 'example' => 12],
                                'anchored_logs' => ['type' => 'integer', 'example' => 11],
                                'unanchored_logs' => ['type' => 'integer', 'example' => 1],
                                'tampered_logs' => ['type' => 'integer', 'example' => 0],
                                'pending_logs' => ['type' => 'integer', 'example' => 0],
                                'verified_logs' => ['type' => 'integer', 'example' => 11],
                                'failed_logs' => ['type' => 'integer', 'example' => 0],
                            ],
                        ],
                        'checked_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ]
            ),
            'SummarizeAuditLogRequestPayload' => [
                'type' => 'object',
                'properties' => [
                    'tier' => [
                        'type' => 'string',
                        'nullable' => true,
                        'enum' => ['fast', 'deep'],
                        'default' => 'fast',
                        'description' => 'Optional AI model tier: `fast` (`gemini-3.5-flash-lite`, thinking=`MINIMAL`) or `deep` (`gemma-4-31b-it`, thinking=`HIGH`). Defaults to `fast`.',
                        'example' => 'fast',
                    ],
                ],
            ],
            'AuditLogSummarizeEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit Summary Regenerated',
                'Audit log narrative summary regenerated successfully.',
                [
                    'allOf' => [
                        ['$ref' => '#/components/schemas/AuditLogItem'],
                        [
                            'type' => 'object',
                            'properties' => [
                                'tier' => ['type' => 'string', 'enum' => ['fast', 'deep'], 'example' => 'fast'],
                            ],
                        ],
                    ],
                ]
            ),
            'AuditAiDigestRequestPayload' => [
                'type' => 'object',
                'properties' => [
                    'module' => ['type' => 'string', 'nullable' => true, 'maxLength' => 60, 'example' => 'attendance'],
                    'event_type' => ['type' => 'string', 'nullable' => true, 'maxLength' => 80, 'example' => 'attendance_recorded'],
                    'verification_status' => ['type' => 'string', 'nullable' => true, 'enum' => Log::VERIFICATION_STATUSES],
                    'actor_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'example' => 1],
                    'date_from' => ['type' => 'string', 'nullable' => true, 'format' => 'date', 'example' => '2026-12-01'],
                    'date_to' => ['type' => 'string', 'nullable' => true, 'format' => 'date', 'example' => '2026-12-07'],
                    'search' => ['type' => 'string', 'nullable' => true, 'maxLength' => 120, 'example' => 'BMIT3173'],
                    'tier' => [
                        'type' => 'string',
                        'nullable' => true,
                        'enum' => ['fast', 'deep'],
                        'default' => 'deep',
                        'description' => 'AI model tier: `fast` (`gemini-3.5-flash-lite` `MINIMAL`) or `deep` (`gemma-4-31b-it` `HIGH`). Defaults to `deep`.',
                        'example' => 'deep',
                    ],
                    'limit' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'maximum' => 100, 'default' => 60, 'example' => 60],
                ],
            ],
            'AuditForensicHashReference' => [
                'type' => 'object',
                'properties' => [
                    'log_id' => ['type' => 'integer', 'example' => 1],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'module' => ['type' => 'string', 'example' => 'attendance'],
                    'event_type' => ['type' => 'string', 'example' => 'attendance_recorded'],
                    'actor_role' => ['type' => 'string', 'nullable' => true, 'example' => 'tutor'],
                    'verification_status' => ['type' => 'string', 'enum' => Log::VERIFICATION_STATUSES, 'example' => Log::VERIFICATION_VERIFIED],
                    'payload_hash' => ['type' => 'string', 'nullable' => true],
                    'blockchain_tx_hash' => ['type' => 'string', 'nullable' => true],
                ],
            ],
            'AuditAiDigestEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit AI Digest Generated',
                'AI forensic compliance digest generated successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'executive_summary' => ['type' => 'string'],
                        'attendance_overview' => ['type' => 'string'],
                        'highlights' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'risk_signals' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                                    'title' => ['type' => 'string'],
                                    'detail' => ['type' => 'string'],
                                    'log_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                                ],
                            ],
                        ],
                        'recommendations' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'referenced_hashes' => [
                            'type' => 'array',
                            'items' => ['$ref' => '#/components/schemas/AuditForensicHashReference'],
                        ],
                        'stats_snapshot' => [
                            'type' => 'object',
                            'properties' => [
                                'analyzed_count' => ['type' => 'integer', 'example' => 15],
                                'total_matching' => ['type' => 'integer', 'example' => 15],
                                'by_module' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                                'by_status' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                                'by_event_type' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                                'date_from' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                                'date_to' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                            ],
                        ],
                        'tier' => ['type' => 'string', 'enum' => ['fast', 'deep'], 'example' => 'deep'],
                        'model_used' => ['type' => 'string', 'example' => 'gemma-4-31b-it'],
                        'thinking_level' => ['type' => 'string', 'example' => 'HIGH'],
                        'ai_provider' => ['type' => 'string', 'example' => 'gemini'],
                        'fallback_reason' => ['type' => 'string', 'nullable' => true],
                        'generated_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ]
            ),
            'AuditAiInvestigateRequestPayload' => [
                'type' => 'object',
                'properties' => [
                    'log_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'description' => 'Optional target log ID for single-log + neighbor segment investigation; omit for global chain scan.', 'example' => 1],
                    'module' => ['type' => 'string', 'nullable' => true, 'maxLength' => 60, 'example' => 'attendance'],
                    'event_type' => ['type' => 'string', 'nullable' => true, 'maxLength' => 80],
                    'verification_status' => ['type' => 'string', 'nullable' => true, 'enum' => Log::VERIFICATION_STATUSES],
                    'date_from' => ['type' => 'string', 'nullable' => true, 'format' => 'date'],
                    'date_to' => ['type' => 'string', 'nullable' => true, 'format' => 'date'],
                    'tier' => [
                        'type' => 'string',
                        'nullable' => true,
                        'enum' => ['fast', 'deep'],
                        'default' => 'deep',
                        'description' => 'AI model tier: `fast` (`gemini-3.5-flash-lite` `MINIMAL`) or `deep` (`gemma-4-31b-it` `HIGH`). Defaults to `deep`.',
                        'example' => 'deep',
                    ],
                    'limit' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'maximum' => 100, 'default' => 60, 'example' => 60],
                ],
            ],
            'AuditAiInvestigateEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit Forensic Investigation Completed',
                'Forensic investigation completed successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'scope' => ['type' => 'string', 'enum' => ['single_log', 'chain_scan'], 'example' => 'single_log'],
                        'target_log_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                        'overall_severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical'], 'example' => 'low'],
                        'summary' => ['type' => 'string'],
                        'root_cause_hypotheses' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'anomalies' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'type' => ['type' => 'string', 'example' => 'tampered_log'],
                                    'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                                    'description' => ['type' => 'string'],
                                    'log_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                                    'hashes' => ['type' => 'array', 'items' => ['type' => 'string']],
                                ],
                            ],
                        ],
                        'affected_chain_segment' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'log_id' => ['type' => 'integer'],
                                    'module' => ['type' => 'string'],
                                    'event_type' => ['type' => 'string'],
                                    'verification_status' => ['type' => 'string', 'enum' => Log::VERIFICATION_STATUSES],
                                    'payload_hash' => ['type' => 'string', 'nullable' => true],
                                    'previous_hash' => ['type' => 'string', 'nullable' => true],
                                    'blockchain_tx_hash' => ['type' => 'string', 'nullable' => true],
                                    'chain_link_intact' => ['type' => 'boolean', 'nullable' => true],
                                ],
                            ],
                        ],
                        'remediation_steps' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'tier' => ['type' => 'string', 'enum' => ['fast', 'deep'], 'example' => 'deep'],
                        'model_used' => ['type' => 'string', 'example' => 'gemma-4-31b-it'],
                        'thinking_level' => ['type' => 'string', 'example' => 'HIGH'],
                        'ai_provider' => ['type' => 'string', 'example' => 'gemini'],
                        'fallback_reason' => ['type' => 'string', 'nullable' => true],
                        'generated_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ]
            ),
            'AuditAiAskRequestPayload' => [
                'type' => 'object',
                'required' => ['question'],
                'properties' => [
                    'question' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 500, 'example' => 'Which audit logs failed verification or show manual attendance overrides?'],
                    'module' => ['type' => 'string', 'nullable' => true, 'maxLength' => 60],
                    'event_type' => ['type' => 'string', 'nullable' => true, 'maxLength' => 80],
                    'verification_status' => ['type' => 'string', 'nullable' => true, 'enum' => Log::VERIFICATION_STATUSES],
                    'date_from' => ['type' => 'string', 'nullable' => true, 'format' => 'date'],
                    'date_to' => ['type' => 'string', 'nullable' => true, 'format' => 'date'],
                    'tier' => [
                        'type' => 'string',
                        'nullable' => true,
                        'enum' => ['fast', 'deep'],
                        'default' => 'deep',
                        'description' => 'AI model tier: `fast` (`gemini-3.5-flash-lite` `MINIMAL`) or `deep` (`gemma-4-31b-it` `HIGH`). Defaults to `deep`.',
                        'example' => 'deep',
                    ],
                    'limit' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'maximum' => 80, 'default' => 50, 'example' => 50],
                ],
            ],
            'AuditForensicCitationItem' => [
                'type' => 'object',
                'properties' => [
                    'log_id' => ['type' => 'integer', 'example' => 1],
                    'timestamp' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'module' => ['type' => 'string', 'example' => 'attendance'],
                    'event_type' => ['type' => 'string', 'example' => 'attendance_recorded'],
                    'actor_role' => ['type' => 'string', 'nullable' => true, 'example' => 'tutor'],
                    'verification_status' => ['type' => 'string', 'enum' => Log::VERIFICATION_STATUSES, 'example' => Log::VERIFICATION_VERIFIED],
                    'summary' => ['type' => 'string'],
                    'payload_hash' => ['type' => 'string', 'nullable' => true],
                    'blockchain_tx_hash' => ['type' => 'string', 'nullable' => true],
                ],
            ],
            'AuditAiAskEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Audit AI Query Answered',
                'Grounded forensic audit Q&A response generated successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'question' => ['type' => 'string'],
                        'answer' => ['type' => 'string'],
                        'confidence' => ['type' => 'string', 'enum' => ['high', 'medium', 'low'], 'example' => 'high'],
                        'citations' => [
                            'type' => 'array',
                            'items' => ['$ref' => '#/components/schemas/AuditForensicCitationItem'],
                        ],
                        'limitations' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'analyzed_count' => ['type' => 'integer', 'example' => 20],
                        'tier' => ['type' => 'string', 'enum' => ['fast', 'deep'], 'example' => 'deep'],
                        'model_used' => ['type' => 'string', 'example' => 'gemma-4-31b-it'],
                        'thinking_level' => ['type' => 'string', 'example' => 'HIGH'],
                        'ai_provider' => ['type' => 'string', 'example' => 'gemini'],
                        'fallback_reason' => ['type' => 'string', 'nullable' => true],
                        'generated_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ]
            ),

            // --- Module 7: User Management & Parent-Student Linking ---
            'UserProfileItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'name' => ['type' => 'string', 'example' => 'Dr. Siti Faculty Admin'],
                    'email' => ['type' => 'string', 'format' => 'email', 'example' => 'admin@tarc.edu.my'],
                    'role' => ['type' => 'string', 'enum' => ['faculty_admin', 'student', 'tutor', 'parent', 'guest'], 'example' => 'faculty_admin'],
                    'raw_role' => ['type' => 'string', 'nullable' => true, 'enum' => ['admin', 'student', 'tutor', 'parent'], 'example' => 'admin'],
                    'status' => ['type' => 'string', 'nullable' => true, 'enum' => ['pending', 'active', 'suspended'], 'example' => 'active'],
                    'profile_picture_url' => ['type' => 'string', 'format' => 'uri', 'nullable' => true, 'description' => 'Profile avatar URL. Private S3 bucket avatars (`profile-pictures/`, `images/`) are automatically serialized as fresh 2-hour (max 7,200s) AWS SigV4 pre-signed S3 URLs; external URLs are returned unchanged.'],
                    'last_login_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'student_profile' => ['type' => 'object', 'nullable' => true],
                    'tutor_profile' => ['type' => 'object', 'nullable' => true],
                    'admin_profile' => ['type' => 'object', 'nullable' => true],
                    'linked_children' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'UserProfileSingleEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'User Profile Retrieved',
                'User profile and linked relationships loaded successfully.',
                ['$ref' => '#/components/schemas/UserProfileItem']
            ),
            'UserIndexEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'User Accounts Listed',
                'Paginated user accounts retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'users' => [
                            'type' => 'array',
                            'items' => ['$ref' => '#/components/schemas/UserProfileItem'],
                        ],
                        'pagination' => ['$ref' => '#/components/schemas/StandardPaginationMeta'],
                    ],
                ]
            ),
            'StoreUserRequestPayload' => [
                'type' => 'object',
                'required' => ['name', 'email', 'role'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 255, 'example' => 'Chong Kah Wai'],
                    'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 255, 'example' => 'student.chong@tarc.edu.my'],
                    'role' => ['type' => 'string', 'enum' => ['admin', 'faculty_admin', 'student', 'tutor', 'parent'], 'example' => 'student'],
                    'status' => ['type' => 'string', 'nullable' => true, 'enum' => ['pending', 'active', 'suspended'], 'default' => 'active'],
                    'password' => ['type' => 'string', 'nullable' => true, 'minLength' => 8, 'maxLength' => 128, 'example' => 'SecurePass#2026'],
                    'profile_picture_url' => ['type' => 'string', 'format' => 'uri', 'nullable' => true, 'maxLength' => 2048, 'description' => 'Optional profile avatar URL. Private S3 pre-signed URLs echoed back are canonicalized to their unsigned S3 object URL before persistence and re-signed for 2 hours on read.'],
                    'profile_picture' => ['type' => 'string', 'format' => 'binary', 'nullable' => true, 'description' => 'Optional uploaded avatar image (`jpg,jpeg,png,webp,gif`, max 10 MB) stored on AWS S3 under `profile-pictures/`'],
                    'student_number' => ['type' => 'string', 'nullable' => true, 'maxLength' => 30, 'description' => 'Required when `role` is `student`.', 'example' => '25WMR09899'],
                    'cohort_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'description' => 'Required when `role` is `student`; validated via Module 1 catalog.', 'example' => 1],
                    'staff_number' => ['type' => 'string', 'nullable' => true, 'maxLength' => 30, 'description' => 'Required when `role` is `tutor`, `admin`, or `faculty_admin`.', 'example' => 'STF-2099'],
                    'faculty_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'description' => 'Required when `role` is `tutor` (optional for `admin`); validated via Module 1 catalog.', 'example' => 1],
                    'student_ids' => ['type' => 'array', 'nullable' => true, 'maxItems' => 20, 'items' => ['type' => 'integer', 'minimum' => 1], 'description' => 'Optional initial linked student IDs when provisioning a `parent` account.'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64, 'example' => 'req-user-provision-001'],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time', 'example' => '2026-12-05T08:10:00Z'],
                ],
            ],
            'ProvisionUserEnvelopeResponse' => $this->standardEnvelopeSchema(
                201,
                'User Account Provisioned',
                'User account and role profile were provisioned and recorded in the audit ledger.',
                [
                    'type' => 'object',
                    'properties' => [
                        'user' => ['$ref' => '#/components/schemas/UserProfileItem'],
                        'role' => ['type' => 'string', 'example' => 'student'],
                        'canonical_role' => ['type' => 'string', 'example' => 'student'],
                        'profile_summary' => ['type' => 'object'],
                    ],
                ]
            ),
            'UpdateUserProfileRequestPayload' => [
                'type' => 'object',
                'description' => 'Strict allowlist accepting only non-privileged fields (`name`, `profile_picture_url`). Privileged attributes are ignored.',
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 255, 'example' => 'Lim Jia Wei (Updated)'],
                    'profile_picture_url' => ['type' => 'string', 'format' => 'uri', 'nullable' => true, 'maxLength' => 2048, 'description' => 'Optional profile avatar URL. Echoed 2-hour AWS S3 pre-signed URLs are canonicalized before persistence and re-signed for 2 hours (max 7,200s) in API responses.', 'example' => 'https://cdn.tarc.edu.my/avatars/student1.png'],
                    'profile_picture' => ['type' => 'string', 'format' => 'binary', 'nullable' => true, 'description' => 'Optional uploaded avatar image (`jpg,jpeg,png,webp,gif`, max 10 MB) stored on AWS S3 under `profile-pictures/`'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'UpdateUserStatusRequestPayload' => [
                'type' => 'object',
                'required' => ['status'],
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['pending', 'active', 'suspended'], 'example' => 'suspended'],
                    'reason' => ['type' => 'string', 'nullable' => true, 'maxLength' => 500, 'example' => 'Temporary suspension pending verification'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'LoginAuditRequestPayload' => [
                'type' => 'object',
                'properties' => [
                    'device_label' => ['type' => 'string', 'nullable' => true, 'maxLength' => 120, 'example' => 'Chrome on macOS'],
                    'user_agent' => ['type' => 'string', 'nullable' => true, 'maxLength' => 500, 'example' => 'Mozilla/5.0 AttendChainPortal/1.0'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'LoginAuditEnvelopeResponse' => $this->standardEnvelopeSchema(
                201,
                'Login Event Recorded',
                'Login timestamp updated, audit event anchored, and security login alert dispatched.',
                [
                    'type' => 'object',
                    'properties' => [
                        'user_id' => ['type' => 'integer', 'example' => 1],
                        'email' => ['type' => 'string', 'format' => 'email', 'example' => 'admin@tarc.edu.my'],
                        'canonical_role' => ['type' => 'string', 'example' => 'faculty_admin'],
                        'last_login_at' => ['type' => 'string', 'format' => 'date-time'],
                        'audit_log_id' => ['type' => 'integer', 'example' => 6],
                        'login_alert' => ['type' => 'object'],
                    ],
                ]
            ),
            'UserRoleResolveEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'User Role Resolved',
                'Canonical and raw user role metadata resolved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'user_id' => ['type' => 'integer', 'example' => 1],
                        'email' => ['type' => 'string', 'format' => 'email', 'example' => 'admin@tarc.edu.my'],
                        'name' => ['type' => 'string', 'example' => 'Dr. Siti Faculty Admin'],
                        'role' => ['type' => 'string', 'example' => 'faculty_admin'],
                        'canonical_role' => ['type' => 'string', 'example' => 'faculty_admin'],
                        'raw_role' => ['type' => 'string', 'nullable' => true, 'example' => 'admin'],
                        'status' => ['type' => 'string', 'nullable' => true, 'example' => 'active'],
                        'student_id' => ['type' => 'integer', 'nullable' => true],
                        'tutor_id' => ['type' => 'integer', 'nullable' => true],
                        'admin_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                    ],
                ]
            ),
            'ParentLinkInvitationItem' => [
                'type' => 'object',
                'description' => 'Sanitized ParentLinkInvitation representation (`code_hash` is strictly hidden).',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'student_id' => ['type' => 'integer', 'example' => 4],
                    'student_number' => ['type' => 'string', 'nullable' => true, 'example' => '25WMR09804'],
                    'student_name' => ['type' => 'string', 'nullable' => true, 'example' => '25WMR09804'],
                    'created_by_user_id' => ['type' => 'integer', 'example' => 1],
                    'parent_email' => ['type' => 'string', 'format' => 'email', 'nullable' => true, 'example' => 'parent.tan@tarc.edu.my'],
                    'code_prefix' => ['type' => 'string', 'example' => 'ATT-DEMO'],
                    'masked_code' => ['type' => 'string', 'example' => 'ATT-DEMO********'],
                    'status' => ['type' => 'string', 'enum' => ParentLinkInvitation::STATUSES, 'example' => ParentLinkInvitation::STATUS_PENDING],
                    'is_expired' => ['type' => 'boolean', 'example' => false],
                    'is_usable' => ['type' => 'boolean', 'example' => true],
                    'expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'accepted_by_parent_user_id' => ['type' => 'integer', 'nullable' => true],
                    'accepted_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'revoked_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'ParentLinksIndexEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Parent Links Retrieved',
                'Parent-student link records retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'scope' => ['type' => 'string', 'example' => 'parent'],
                        'parent_user_id' => ['type' => 'integer', 'nullable' => true],
                        'student_id' => ['type' => 'integer', 'nullable' => true],
                        'linked_student_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'linked_students' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'linked_parents' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'invitations' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/ParentLinkInvitationItem']],
                        'total_links' => ['type' => 'integer', 'nullable' => true],
                        'links' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'pending_invitations_count' => ['type' => 'integer', 'nullable' => true],
                    ],
                ]
            ),
            'ParentLinkVerifyEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Parent Link Verified',
                'Parent-student link authorization status verified successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'linked' => ['type' => 'boolean', 'example' => true],
                        'parent_user_id' => ['type' => 'integer', 'example' => 3],
                        'student_id' => ['type' => 'integer', 'example' => 1],
                        'parent_exists' => ['type' => 'boolean', 'example' => true],
                        'student_exists' => ['type' => 'boolean', 'example' => true],
                    ],
                ]
            ),
            'CreateParentInvitationRequestPayload' => [
                'type' => 'object',
                'properties' => [
                    'student_id' => ['type' => 'integer', 'nullable' => true, 'description' => 'Required for `faculty_admin`; defaults to authenticated student profile when called by a `student`.', 'example' => 1],
                    'parent_email' => ['type' => 'string', 'format' => 'email', 'nullable' => true, 'maxLength' => 255, 'description' => 'Optional email binding restricting redemption to a specific parent account.', 'example' => 'parent.tan@tarc.edu.my'],
                    'ttl_minutes' => ['type' => 'integer', 'nullable' => true, 'minimum' => 5, 'maximum' => 10080, 'default' => 60, 'example' => 60],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'CreateParentInvitationEnvelopeResponse' => $this->standardEnvelopeSchema(
                201,
                'Parent Link Invitation Created',
                'Single-use parent link invitation created. Record the invite_code now; it is displayed only once.',
                [
                    'type' => 'object',
                    'properties' => [
                        'invitation' => ['$ref' => '#/components/schemas/ParentLinkInvitationItem'],
                        'invite_code' => ['type' => 'string', 'example' => 'ATT-9F4A2C81E0B7'],
                    ],
                ]
            ),
            'AcceptParentInvitationRequestPayload' => [
                'type' => 'object',
                'required' => ['invite_code'],
                'properties' => [
                    'invite_code' => ['type' => 'string', 'minLength' => 6, 'maxLength' => 64, 'example' => 'ATT-DEMO20269804'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'AcceptParentInvitationEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Parent Link Established',
                'Invitation redeemed and parent-student link established successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'invitation' => ['$ref' => '#/components/schemas/ParentLinkInvitationItem'],
                        'student' => [
                            'type' => 'object',
                            'properties' => [
                                'id' => ['type' => 'integer', 'example' => 4],
                                'student_number' => ['type' => 'string', 'example' => '25WMR09804'],
                                'name' => ['type' => 'string', 'example' => '25WMR09804'],
                                'email' => ['type' => 'string', 'format' => 'email', 'nullable' => true],
                            ],
                        ],
                        'parent_user_id' => ['type' => 'integer', 'example' => 4],
                        'linked' => ['type' => 'boolean', 'example' => true],
                        'notifications' => ['type' => 'object'],
                    ],
                ]
            ),
            'RevokeParentInvitationEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Parent Link Invitation Revoked',
                'Parent link invitation has been revoked and recorded in the audit ledger.',
                ['$ref' => '#/components/schemas/ParentLinkInvitationItem']
            ),
            'RotateApiTokenEnvelopeResponse' => $this->standardEnvelopeSchema(
                201,
                'API Token Rotated',
                'Personal API bearer token rotated. Record the access_token now; it is displayed only once.',
                [
                    'type' => 'object',
                    'properties' => [
                        'user_id' => ['type' => 'integer', 'example' => 1],
                        'token_type' => ['type' => 'string', 'example' => 'Bearer'],
                        'access_token' => ['type' => 'string', 'description' => 'One-time 64-character CSPRNG hex token (only SHA-256 hash stored server-side).', 'example' => '9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08'],
                        'token_prefix' => ['type' => 'string', 'example' => '9f86d081'],
                        'rotated_at' => ['type' => 'string', 'format' => 'date-time'],
                        'audit_log_id' => ['type' => 'integer', 'example' => 10],
                    ],
                ]
            ),
            'RevokeApiTokenEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'API Token Revoked',
                'Personal API bearer token revoked and recorded in the audit ledger.',
                [
                    'type' => 'object',
                    'properties' => [
                        'user_id' => ['type' => 'integer', 'example' => 1],
                        'revoked' => ['type' => 'boolean', 'example' => true],
                        'had_active_token' => ['type' => 'boolean', 'example' => true],
                        'revoked_at' => ['type' => 'string', 'format' => 'date-time'],
                        'audit_log_id' => ['type' => 'integer', 'example' => 11],
                    ],
                ]
            ),
            'RevokeParentLinkRequestPayload' => [
                'type' => 'object',
                'properties' => [
                    'parent_user_id' => ['type' => 'integer', 'nullable' => true, 'description' => 'Required when revoked by `student` or `faculty_admin`; optional/self when revoked by `parent`.', 'example' => 3],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'RevokeParentLinkEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Parent Link Revoked',
                'Parent-student link has been revoked and logged to the audit ledger.',
                [
                    'type' => 'object',
                    'properties' => [
                        'parent_user_id' => ['type' => 'integer', 'example' => 3],
                        'student_id' => ['type' => 'integer', 'example' => 1],
                        'linked' => ['type' => 'boolean', 'example' => false],
                    ],
                ]
            ),
            'UserStatsEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'User Statistics Retrieved',
                'Aggregated user account and parent-student linking statistics retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'total_users' => ['type' => 'integer', 'example' => 25],
                        'by_role' => [
                            'type' => 'object',
                            'properties' => [
                                'admin' => ['type' => 'integer', 'example' => 2],
                                'tutor' => ['type' => 'integer', 'example' => 5],
                                'student' => ['type' => 'integer', 'example' => 14],
                                'parent' => ['type' => 'integer', 'example' => 4],
                            ],
                            'additionalProperties' => ['type' => 'integer'],
                        ],
                        'by_status' => [
                            'type' => 'object',
                            'properties' => [
                                'active' => ['type' => 'integer', 'example' => 22],
                                'pending' => ['type' => 'integer', 'example' => 2],
                                'suspended' => ['type' => 'integer', 'example' => 1],
                            ],
                            'additionalProperties' => ['type' => 'integer'],
                        ],
                        'google_linked_count' => ['type' => 'integer', 'example' => 12],
                        'api_token_enabled_count' => ['type' => 'integer', 'example' => 6],
                        'active_last_7_days_count' => ['type' => 'integer', 'example' => 15],
                        'parent_student_links_count' => ['type' => 'integer', 'example' => 4],
                        'pending_parent_invitations_count' => ['type' => 'integer', 'example' => 2],
                    ],
                ]
            ),
            'UserOptionsEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'User Provisioning Options Retrieved',
                'Role, status, academic catalog, and parent-student linking options retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'roles' => ['type' => 'array', 'items' => ['type' => 'string'], 'example' => ['admin', 'tutor', 'student', 'parent']],
                        'statuses' => ['type' => 'array', 'items' => ['type' => 'string'], 'example' => ['active', 'pending', 'suspended']],
                        'faculties' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'integer', 'example' => 1],
                                    'code' => ['type' => 'string', 'example' => 'FOCS'],
                                    'name' => ['type' => 'string', 'example' => 'Faculty of Computing and Information Technology'],
                                    'source' => ['type' => 'string', 'example' => 'local_eloquent'],
                                ],
                            ],
                        ],
                        'cohorts' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'integer', 'example' => 1],
                                    'intake_code' => ['type' => 'string', 'example' => '202506'],
                                    'programme_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                                    'programme_code' => ['type' => 'string', 'example' => 'RDS'],
                                    'programme_name' => ['type' => 'string', 'example' => 'Bachelor of Computer Science (Data Science)'],
                                    'faculty_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                                    'faculty_code' => ['type' => 'string', 'example' => 'FOCS'],
                                    'label' => ['type' => 'string', 'example' => 'RDS · 202506 (FOCS)'],
                                    'source' => ['type' => 'string', 'example' => 'local_eloquent'],
                                ],
                            ],
                        ],
                        'students' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'integer', 'example' => 1],
                                    'user_id' => ['type' => 'integer', 'nullable' => true, 'example' => 10],
                                    'student_number' => ['type' => 'string', 'example' => '25WMR09804'],
                                    'name' => ['type' => 'string', 'example' => 'Tan Wei Lun'],
                                    'email' => ['type' => 'string', 'format' => 'email', 'nullable' => true, 'example' => 'student.tan@tarc.edu.my'],
                                    'cohort_id' => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                                ],
                            ],
                        ],
                        'parents' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'integer', 'example' => 3],
                                    'name' => ['type' => 'string', 'example' => 'Mr. Lim Kok Wing'],
                                    'email' => ['type' => 'string', 'format' => 'email', 'example' => 'parent.lim@tarc.edu.my'],
                                    'status' => ['type' => 'string', 'enum' => ['active', 'pending', 'suspended'], 'example' => 'active'],
                                ],
                            ],
                        ],
                    ],
                ]
            ),
            'BulkUpdateUserStatusRequestPayload' => [
                'type' => 'object',
                'required' => ['user_ids', 'status'],
                'properties' => [
                    'user_ids' => [
                        'type' => 'array',
                        'minItems' => 1,
                        'maxItems' => 100,
                        'uniqueItems' => true,
                        'items' => ['type' => 'integer', 'minimum' => 1],
                        'example' => [2, 3, 4],
                    ],
                    'status' => ['type' => 'string', 'enum' => ['active', 'pending', 'suspended'], 'example' => 'suspended'],
                    'reason' => ['type' => 'string', 'nullable' => true, 'maxLength' => 255, 'example' => 'Semester end account suspension'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'BulkUpdateUserStatusEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Bulk User Status Updated',
                'Eligible user account statuses updated and audited successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'updated_count' => ['type' => 'integer', 'example' => 2],
                        'unchanged_count' => ['type' => 'integer', 'example' => 1],
                        'target_status' => ['type' => 'string', 'enum' => ['active', 'pending', 'suspended'], 'example' => 'suspended'],
                        'updated_user_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'example' => [2, 3]],
                        'unchanged_user_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'example' => [4]],
                    ],
                ]
            ),
            'DirectParentLinkRequestPayload' => [
                'type' => 'object',
                'required' => ['parent_user_id', 'student_id'],
                'properties' => [
                    'parent_user_id' => ['type' => 'integer', 'minimum' => 1, 'example' => 3],
                    'student_id' => ['type' => 'integer', 'minimum' => 1, 'example' => 1],
                    'note' => ['type' => 'string', 'nullable' => true, 'maxLength' => 255, 'example' => 'Verified guardian documentation at Faculty Office'],
                    'request_id' => ['type' => 'string', 'nullable' => true, 'maxLength' => 64],
                    'timestamp' => ['type' => 'string', 'nullable' => true, 'format' => 'date-time'],
                ],
            ],
            'DirectParentLinkEnvelopeResponse' => $this->standardEnvelopeSchema(
                201,
                'Parent-Student Link Created',
                'Parent-student link created directly by administrator and recorded in the audit ledger.',
                [
                    'type' => 'object',
                    'properties' => [
                        'linked' => ['type' => 'boolean', 'example' => true],
                        'parent_user_id' => ['type' => 'integer', 'example' => 3],
                        'parent_name' => ['type' => 'string', 'example' => 'Mr. Lim Kok Wing'],
                        'parent_email' => ['type' => 'string', 'format' => 'email', 'example' => 'parent.lim@tarc.edu.my'],
                        'student_id' => ['type' => 'integer', 'example' => 1],
                        'student_number' => ['type' => 'string', 'example' => '25WMR09804'],
                        'student_name' => ['type' => 'string', 'example' => 'Lim Jia Wei'],
                        'note' => ['type' => 'string', 'nullable' => true],
                        'linked_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        'student' => [
                            'type' => 'object',
                            'properties' => [
                                'id' => ['type' => 'integer', 'example' => 1],
                                'student_number' => ['type' => 'string', 'example' => '25WMR09804'],
                                'name' => ['type' => 'string', 'example' => 'Lim Jia Wei'],
                                'email' => ['type' => 'string', 'format' => 'email', 'nullable' => true],
                            ],
                        ],
                        'notifications' => [
                            'type' => 'object',
                            'properties' => [
                                'parent' => ['type' => 'object', 'nullable' => true],
                                'student' => ['type' => 'object', 'nullable' => true],
                            ],
                        ],
                    ],
                ]
            ),
            'ParentLinkInvitationListItem' => [
                'type' => 'object',
                'description' => 'Sanitized paginated ParentLinkInvitation record (`code_hash` hidden, effective expiry computed as `status`).',
                'properties' => [
                    'id' => ['type' => 'integer', 'example' => 1],
                    'student_id' => ['type' => 'integer', 'example' => 4],
                    'student_number' => ['type' => 'string', 'nullable' => true, 'example' => '25WMR09804'],
                    'student_name' => ['type' => 'string', 'nullable' => true, 'example' => 'Tan Wei Lun'],
                    'parent_email' => ['type' => 'string', 'format' => 'email', 'nullable' => true, 'example' => 'parent.tan@tarc.edu.my'],
                    'code_prefix' => ['type' => 'string', 'example' => 'ATT-DEMO'],
                    'masked_code' => ['type' => 'string', 'example' => 'ATT-DEMO********'],
                    'status' => ['type' => 'string', 'enum' => ParentLinkInvitation::STATUSES, 'example' => ParentLinkInvitation::STATUS_PENDING],
                    'raw_status' => ['type' => 'string', 'enum' => ParentLinkInvitation::STATUSES, 'example' => ParentLinkInvitation::STATUS_PENDING],
                    'expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'accepted_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'revoked_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'created_by_user_id' => ['type' => 'integer', 'example' => 1],
                    'accepted_by_parent_user_id' => ['type' => 'integer', 'nullable' => true],
                ],
            ],
            'ParentLinkInvitationIndexEnvelopeResponse' => $this->standardEnvelopeSchema(
                200,
                'Parent Link Invitations Retrieved',
                'Scoped parent-student link invitations retrieved successfully.',
                [
                    'type' => 'object',
                    'properties' => [
                        'invitations' => [
                            'type' => 'array',
                            'items' => ['$ref' => '#/components/schemas/ParentLinkInvitationListItem'],
                        ],
                        'pagination' => ['$ref' => '#/components/schemas/StandardPaginationMeta'],
                    ],
                ]
            ),
        ];
    }

    /**
     * Build a typed StandardApiEnvelope response schema for Module 6 & Module 7 endpoints.
     *
     * @param  array<string, mixed>  $dataSchema
     * @return array<string, mixed>
     */
    private function standardEnvelopeSchema(
        int $statusExample,
        string $titleExample,
        string $descExample,
        array $dataSchema
    ): array {
        return [
            'type' => 'object',
            'required' => ['status', 'title', 'desc', 'ip_addr', 'timestamp', 'data'],
            'properties' => [
                'status' => ['type' => 'integer', 'example' => $statusExample],
                'title' => ['type' => 'string', 'example' => $titleExample],
                'desc' => ['type' => 'string', 'example' => $descExample],
                'ip_addr' => ['type' => 'string', 'example' => '127.0.0.1'],
                'timestamp' => ['type' => 'string', 'format' => 'date-time', 'example' => '2026-12-05T08:00:00Z'],
                'data' => $dataSchema,
            ],
        ];
    }
}
