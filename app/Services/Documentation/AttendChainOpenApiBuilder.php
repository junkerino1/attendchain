<?php

/**
 * Author: Chaw Chun Jia (2509815), Chen Zhi Yi (2509817)
 * Module: API Documentation (OpenAPI / Swagger Builder)
 * Description: Dynamically constructs an OpenAPI 3.0.3 specification covering all Modules 1, 3, 4 & 5
 *              REST endpoints, organized into numbered business modules with Bearer authentication.
 */

namespace App\Services\Documentation;

use App\Models\ClassReplacementRequest;
use App\Models\LeaveRequest;
use App\Models\NotificationRecord;

class AttendChainOpenApiBuilder
{
    /**
     * Build the full OpenAPI 3.0.3 specification array.
     *
     * @return array<string, mixed>
     */
    public function build(string $serverUrl): array
    {
        return [
            'openapi' => '3.0.3',
            'info' => $this->buildInfo(),
            'servers' => [
                [
                    'url' => rtrim($serverUrl, '/'),
                    'description' => 'Active AttendChain API Server',
                ],
            ],
            'tags' => config('swagger.tags', []),
            'paths' => array_merge(
                $this->buildTimetablePaths(),
                $this->buildStaffingAndVenuePaths(),
                $this->buildAnalyticsPaths(),
                $this->buildAlertPolicyPaths(),
                $this->buildParentPortalPaths(),
                $this->buildNotificationPaths(),
                $this->buildLeaveApplicationPaths(),
                $this->buildLeaveQuotaPaths(),
                $this->buildClassReplacementPaths(),
            ),
            'components' => [
                'securitySchemes' => $this->buildSecuritySchemes(),
                'schemas' => $this->buildSchemas(),
                'responses' => $this->buildCommonResponses(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildInfo(): array
    {
        $demoTokens = array_keys((array) config('attendchain.demo_auth.api_tokens', []));
        $internalToken = (string) config('attendchain.integration.internal_api_token', 'attendchain-internal-dev-token');

        return [
            'title' => (string) config('swagger.title', 'AttendChain API Documentation'),
            'version' => (string) config('swagger.version', '1.0.0'),
            'description' => implode("\n\n", [
                'RESTful APIs for AttendChain academic scheduling, leave & quota management, analytics, parent monitoring portal, and notification delivery (organized by business module).',
                'All `/api/*` JSON responses are wrapped by `ApiEnvelope` into `{ "status": <http_code>, "success": <bool>, "message": <string>, "data": <payload>, "meta": { "timestamp": ... } }`.',
                'Click **Authorize** and paste a Bearer token (no need to include the `Bearer ` prefix):',
                '- **Active JWT / Token Flow**: Sign in via `POST /api/auth/dev-login` (with `{ "email": "admin@tarc.edu.my" }` or `"parent.lim@tarc.edu.my"`) or `POST /api/auth/google`, or issue a per-user API token via `php artisan api:issue-token {user_id}`.',
                '- **Internal Microservice Dispatch Token**: `' . $internalToken . '` (`ATTENDCHAIN_INTERNAL_API_TOKEN`)',
                '- **Legacy Reference Tokens**: `' . implode('`, `', $demoTokens) . '`',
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
                    'description' => 'Runs the constraint solver for the specified `term_code` (and optional `academic_level`) and stores a new draft version. Note: bearer token check is currently disabled in `GenerateTimetableController`.',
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
                    'description' => 'Deletes a timetable draft and its slots provided it is still in `draft` status and has no dated class sessions. Requires `TIMETABLE_API_TOKEN`.',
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
            '/api/teacher/eligibility' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List eligible courses for a teacher',
                    'description' => 'Returns courses a teacher is qualified to teach across all terms. Requires `TIMETABLE_API_TOKEN`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('teacher_id', 'integer', 'Existing teacher ID', true, 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Teacher eligibility list retrieved', 'TeacherEligibilityListResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Grant teacher eligibility for a course',
                    'description' => 'Idempotently records that a teacher is eligible to teach a course. Requires `TIMETABLE_API_TOKEN`.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('TeacherEligibilityRequest', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Eligibility saved', 'TeacherEligibilityMutationResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/course/assign' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Assign lecturer and tutor list to a course offering',
                    'description' => 'Assigns the lecturer and distributes tutorial/practical groups across the specified tutor IDs. Requires `TIMETABLE_API_TOKEN`.',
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
                    'description' => 'Reassigns tutorial/practical sections for the teaching class group. Requires `TIMETABLE_API_TOKEN`.',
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
                    'description' => 'Creates a venue (`hall`, `classroom`, or `lab`) with a unique code. Requires `TIMETABLE_API_TOKEN`.',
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
                    'description' => 'Updates `venue_type`, `capacity`, and `access_type` for an existing venue identified by `code`. Requires `TIMETABLE_API_TOKEN`.',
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
                    'description' => 'Records a dated unavailability window (`Y-m-d H:i:s`) for a venue identified by `code`. Requires `TIMETABLE_API_TOKEN`.',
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
                    'description' => 'Executes one or all Analytics Strategy algorithms (`turn_up`, `low_attendance`, `leave_trends`, `all`) and returns effective policy and notification stats. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $this->analyticsFilterParameters(true, ['turn_up', 'low_attendance', 'leave_trends', 'all'], 'all'),
                    'responses' => [
                        '200' => $this->jsonResponse('Analytics overview report', 'AnalyticsOverviewResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/analytics/filters' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get dropdown filter options for analytics',
                    'description' => 'Returns academic terms, faculties, and course offerings for dashboard filter selectors. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Analytics filter metadata', 'AnalyticsFiltersResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                    ],
                ],
            ],
            '/api/analytics/turn-up-rates' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Compute class turn-up rates across courses',
                    'description' => 'Runs `TurnUpRateStrategy` across filtered sessions. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $filterParams,
                    'responses' => [
                        '200' => $this->jsonResponse('Turn-up rate metrics', 'AnalyticsStrategyResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/analytics/low-attendance' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Identify students below attendance or late thresholds',
                    'description' => 'Runs `LowAttendanceRiskStrategy` against active threshold policies or explicit `threshold` override. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $filterParams,
                    'responses' => [
                        '200' => $this->jsonResponse('At-risk student list', 'AnalyticsStrategyResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/analytics/leave-replacement-trends' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Analyze student leave & class replacement trends',
                    'description' => 'Runs `LeaveReplacementTrendStrategy` summarizing approved/pending/rejected leaves and replacements. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'parameters' => $filterParams,
                    'responses' => [
                        '200' => $this->jsonResponse('Leave and replacement trend report', 'AnalyticsStrategyResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/analytics/export' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Download analytics report as CSV',
                    'description' => 'Streams UTF-8 CSV data for the selected strategy (`low_attendance`, `turn_up`, `leave_trends`). Allowed roles: `faculty_admin`, `tutor`.',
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
                    ],
                ],
            ],
            '/api/analytics/low-attendance/notify' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Trigger low-attendance notifications to students & parents',
                    'description' => 'Evaluates at-risk students via `LowAttendanceRiskStrategy` and fires Observer-based notifications while enforcing cooldown unless `force: true`. Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('TriggerLowAttendanceAlertRequest', false),
                    'responses' => [
                        '200' => $this->jsonResponse('Low-attendance notification summary', 'TriggerLowAttendanceResponse'),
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
    private function buildAlertPolicyPaths(): array
    {
        $tag = '04. Alert Policies';
        $sec = $this->bearerSecurity();

        return [
            '/api/analytics/policies' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List active/configured alert policies and defaults',
                    'description' => 'Returns configured term and global `AnalyticsAlertPolicy` records plus resolved effective defaults. Allowed roles: `faculty_admin`, `tutor`.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Policy list and effective defaults', 'AlertPolicyListResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                    ],
                ],
                'put' => [
                    'tags' => [$tag],
                    'summary' => 'Create or update global or term-specific alert policy',
                    'description' => 'Upserts low-attendance threshold, late warning count, and alert cooldown days for `academic_term_id` (or global when `null`). Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('UpdateAlertPolicyRequest', true),
                    'responses' => [
                        '200' => $this->jsonResponse('Alert policy updated', 'AlertPolicyMutationResponse'),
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
    private function buildParentPortalPaths(): array
    {
        $tag = '05. Parent Monitoring Portal';
        $sec = $this->bearerSecurity();

        return [
            '/api/parent/students' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'List children linked to the authenticated parent',
                    'description' => 'Returns only students explicitly linked to the signed-in `parent` account (`demo-parent-lim-token` or `demo-parent-tan-token`). Strictly enforces parent role & BOLA boundary.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('Linked student list', 'ParentStudentListResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                    ],
                ],
            ],
            '/api/parent/students/{student}/overview' => [
                'get' => [
                    'tags' => [$tag],
                    'summary' => 'Get attendance, schedule, leave & alerts for a linked child',
                    'description' => 'Returns comprehensive academic monitoring data for a linked student. Accessing an unlinked student returns `403 Forbidden` via `StudentParentPolicy`.',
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
                    ],
                ],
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
                    'description' => 'Returns paginated notifications scoped to the authenticated user (or all users when `scope=all` and role is `faculty_admin`), plus unread count.',
                    'security' => $sec,
                    'parameters' => [
                        $this->queryParam('event_type', 'string', 'Filter by event type', false, null, NotificationRecord::EVENT_TYPES),
                        $this->queryParam('status', 'string', 'Filter by delivery status', false, null, NotificationRecord::STATUSES),
                        $this->queryParam('unread_only', 'boolean', 'Return only unread notifications', false, false),
                        $this->queryParam('per_page', 'integer', 'Items per page (1-100)', false, 15),
                        $this->queryParam('scope', 'string', 'Scope (`mine` or `all` for faculty_admin)', false, 'mine', ['mine', 'all']),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Paginated notifications and unread_count', 'NotificationIndexResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/notifications/{notification}/read' => [
                'patch' => [
                    'tags' => [$tag],
                    'summary' => 'Mark a notification as read',
                    'description' => 'Marks a single notification belonging to the current user (or any notification for `faculty_admin`) as read via `NotificationPolicy`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('notification', 'integer', 'Notification record ID', 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Notification marked as read', 'NotificationSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '404' => $this->errorRef('NotFound'),
                    ],
                ],
            ],
            '/api/notifications/read-all' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Mark all unread notifications as read',
                    'description' => 'Marks all unread notifications owned by the authenticated user as read and returns the updated row count.',
                    'security' => $sec,
                    'responses' => [
                        '200' => $this->jsonResponse('All unread notifications marked read', 'MarkAllReadResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                    ],
                ],
            ],
            '/api/notifications/dispatch' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Dispatch an in-app and/or AWS SES email notification',
                    'description' => 'Sanitizes subject/body and executes Observer pipeline (`NotificationPersistenceObserver`, `AwsSesEmailObserver`, `LowAttendanceCooldownObserver`). Accepts `faculty_admin` or `internal_service` token.',
                    'security' => $sec,
                    'requestBody' => $this->jsonRequestBody('DispatchNotificationRequest', true),
                    'responses' => [
                        '201' => $this->jsonResponse('Notification dispatched and persisted', 'NotificationSingleResponse'),
                        '401' => $this->errorRef('Unauthorized'),
                        '403' => $this->errorRef('Forbidden'),
                        '422' => $this->errorRef('ValidationError'),
                    ],
                ],
            ],
            '/api/notifications/{notification}/retry' => [
                'post' => [
                    'tags' => [$tag],
                    'summary' => 'Retry email delivery for a failed notification',
                    'description' => 'Re-attempts AWS SES email delivery for a notification currently in `failed` status. Restricted to `faculty_admin`.',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('notification', 'integer', 'Failed notification ID', 1),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse('Retry outcome with refreshed notification record', 'NotificationSingleResponse'),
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
                    'requestBody' => $this->jsonRequestBody('StoreLeaveRequestPayload', true),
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
                    'summary' => 'View or download supporting attachment file',
                    'description' => 'Streams the uploaded supporting photo/PDF inline after verifying `LeaveRequestPolicy::view` (strict BOLA/IDOR enforcement).',
                    'security' => $sec,
                    'parameters' => [
                        $this->pathParam('leaveRequest', 'integer', 'Leave request ID', 1),
                    ],
                    'responses' => [
                        '200' => ['description' => 'Inline file stream (PDF/image/document)'],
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
            $this->queryParam('date_from', 'string', 'Start date (`YYYY-MM-DD`)', false, null, null, 'date'),
            $this->queryParam('date_to', 'string', 'End date (`YYYY-MM-DD`, >= `date_from`)', false, null, null, 'date'),
            $this->queryParam('threshold', 'number', 'Optional minimum attendance percentage override (0-100)', false),
            $this->queryParam('limit', 'integer', 'Maximum rows to return (1-500)', false, 100),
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
        return [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/' . $schemaName],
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
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSharedSchemas(): array
    {
        return [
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
            'TeacherEligibilityListResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'teacher_id' => ['type' => 'integer'],
                    'courses' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'course_id' => ['type' => 'integer'],
                                'code' => ['type' => 'string'],
                                'name' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
            ],
            'TeacherEligibilityRequest' => [
                'type' => 'object',
                'required' => ['teacher_id', 'course_id'],
                'properties' => [
                    'teacher_id' => ['type' => 'integer', 'example' => 1],
                    'course_id' => ['type' => 'integer', 'example' => 1],
                ],
            ],
            'TeacherEligibilityMutationResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'teacher_id' => ['type' => 'integer'],
                    'course_id' => ['type' => 'integer'],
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
                'required' => ['class_id', 'teacher_id'],
                'properties' => [
                    'class_id' => ['type' => 'integer', 'example' => 2],
                    'teacher_id' => ['type' => 'integer', 'minimum' => 1, 'example' => 3],
                ],
            ],
            'ClassAssignResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'class_id' => ['type' => 'integer'],
                    'teacher_id' => ['type' => 'integer'],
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
                ],
            ],
            'VenueMutationResponse' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'example' => 'success'],
                    'venue' => ['type' => 'object'],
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
                    'filter' => ['type' => 'object'],
                    'active_policy' => ['$ref' => '#/components/schemas/AnalyticsPolicySummary'],
                    'reports' => ['type' => 'object', 'additionalProperties' => ['type' => 'object']],
                    'notification_stats' => [
                        'type' => 'object',
                        'properties' => [
                            'total' => ['type' => 'integer'],
                            'sent' => ['type' => 'integer'],
                            'failed' => ['type' => 'integer'],
                            'low_attendance_sent' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
            'AnalyticsFiltersResponse' => [
                'type' => 'object',
                'properties' => [
                    'terms' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'faculties' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'course_offerings' => ['type' => 'array', 'items' => ['type' => 'object']],
                ],
            ],
            'AnalyticsStrategyResponse' => [
                'type' => 'object',
                'properties' => [
                    'strategy' => ['type' => 'string'],
                    'summary' => ['type' => 'object'],
                    'rows' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'meta' => ['type' => 'object'],
                ],
            ],
            'TriggerLowAttendanceAlertRequest' => [
                'type' => 'object',
                'properties' => [
                    'student_id' => ['type' => 'integer', 'nullable' => true],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true],
                    'force' => ['type' => 'boolean', 'default' => false],
                ],
            ],
            'TriggerLowAttendanceResponse' => [
                'type' => 'object',
                'properties' => [
                    'evaluated_at_risk' => ['type' => 'integer'],
                    'notifications_created' => ['type' => 'integer'],
                    'skipped_cooldown' => ['type' => 'integer'],
                    'details' => ['type' => 'array', 'items' => ['type' => 'object']],
                ],
            ],
            'AlertPolicyListResponse' => [
                'type' => 'object',
                'properties' => [
                    'policies' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'effective_default' => ['$ref' => '#/components/schemas/AnalyticsPolicySummary'],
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
                ],
            ],
            'AlertPolicyMutationResponse' => [
                'type' => 'object',
                'properties' => [
                    'message' => ['type' => 'string', 'example' => 'Alert policy saved.'],
                    'policy' => ['type' => 'object'],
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
                    'students' => ['type' => 'array', 'items' => ['type' => 'object']],
                ],
            ],
            'ParentStudentOverviewResponse' => [
                'type' => 'object',
                'properties' => [
                    'student' => ['type' => 'object'],
                    'policy' => ['$ref' => '#/components/schemas/AnalyticsPolicySummary'],
                    'overall_attendance_percentage' => ['type' => 'number', 'format' => 'float'],
                    'is_below_threshold' => ['type' => 'boolean'],
                    'course_attendance' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'recent_sessions' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'weekly_timetable' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'leave_overview' => ['type' => 'object'],
                    'recent_alerts' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/NotificationItem']],
                    'data_sources' => ['type' => 'object'],
                ],
            ],
            'NotificationItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'recipient_user_id' => ['type' => 'integer'],
                    'student_id' => ['type' => 'integer', 'nullable' => true],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true],
                    'leave_request_id' => ['type' => 'integer', 'nullable' => true],
                    'class_replacement_request_id' => ['type' => 'integer', 'nullable' => true],
                    'event_type' => ['type' => 'string', 'enum' => NotificationRecord::EVENT_TYPES],
                    'channel' => ['type' => 'string', 'enum' => NotificationRecord::CHANNELS],
                    'recipient_email' => ['type' => 'string', 'format' => 'email', 'example' => 'parent.lim@tarc.edu.my'],
                    'subject' => ['type' => 'string'],
                    'message' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => NotificationRecord::STATUSES],
                    'ses_message_id' => ['type' => 'string', 'nullable' => true],
                    'error_message' => ['type' => 'string', 'nullable' => true],
                    'sent_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                    'read_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                ],
            ],
            'NotificationIndexResponse' => [
                'type' => 'object',
                'properties' => [
                    'notifications' => [
                        'type' => 'object',
                        'description' => 'Laravel LengthAwarePaginator payload containing `data` and pagination metadata.',
                    ],
                    'unread_count' => ['type' => 'integer'],
                ],
            ],
            'DispatchNotificationRequest' => [
                'type' => 'object',
                'required' => ['recipient_user_id', 'event_type', 'subject', 'message'],
                'properties' => [
                    'recipient_user_id' => ['type' => 'integer', 'example' => 2],
                    'event_type' => ['type' => 'string', 'enum' => NotificationRecord::EVENT_TYPES, 'example' => NotificationRecord::EVENT_LOW_ATTENDANCE],
                    'channel' => ['type' => 'string', 'nullable' => true, 'enum' => NotificationRecord::CHANNELS, 'example' => NotificationRecord::CHANNEL_BOTH],
                    'subject' => ['type' => 'string', 'maxLength' => 255, 'example' => 'Attendance Advisory Notice'],
                    'message' => ['type' => 'string', 'maxLength' => 5000, 'example' => 'Please review your attendance standing for this week.'],
                    'student_id' => ['type' => 'integer', 'nullable' => true],
                    'course_offering_id' => ['type' => 'integer', 'nullable' => true],
                    'academic_term_id' => ['type' => 'integer', 'nullable' => true],
                    'leave_request_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1],
                    'class_replacement_request_id' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1],
                    'metadata' => ['type' => 'object', 'nullable' => true],
                ],
            ],
            'NotificationSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'notification' => ['$ref' => '#/components/schemas/NotificationItem'],
                ],
            ],
            'MarkAllReadResponse' => [
                'type' => 'object',
                'properties' => [
                    'updated' => ['type' => 'integer'],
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
                    'attachment' => ['type' => 'string', 'format' => 'binary', 'nullable' => true, 'description' => 'Optional uploaded file (`pdf,jpg,jpeg,png,doc,docx`, max 5 MB)'],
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
}
