<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: API Documentation (OpenAPI / Swagger Builder)
 * Description: Dynamically constructs an OpenAPI 3.0.3 specification covering all Modules 1, 4 & 5
 *              REST endpoints, organized into numbered business modules with Bearer authentication.
 */

namespace App\Services\Documentation;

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
            'version' => (string) config('swagger.version', 'v1'),
            'description' => implode("\n\n", [
                'RESTful APIs for AttendChain academic scheduling, analytics, parent monitoring portal, and notification delivery (organized by business module).',
                'Click **Authorize** and paste a Bearer token (no need to include the `Bearer ` prefix):',
                '- **Module 4 & 5 Demo Tokens**: `' . implode('`, `', $demoTokens) . '`',
                '- **Internal Microservice Dispatch Token**: `' . $internalToken . '`',
                '- **Module 1 Staffing/Venue/Draft Token**: Configured via `TIMETABLE_API_TOKEN` in `.env`',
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
            '/api/v1/analytics/overview' => [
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
            '/api/v1/analytics/filters' => [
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
            '/api/v1/analytics/turn-up-rates' => [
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
            '/api/v1/analytics/low-attendance' => [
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
            '/api/v1/analytics/leave-replacement-trends' => [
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
            '/api/v1/analytics/export' => [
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
            '/api/v1/analytics/low-attendance/notify' => [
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
            '/api/v1/analytics/policies' => [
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
            '/api/v1/parent/students' => [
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
            '/api/v1/parent/students/{student}/overview' => [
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
            '/api/v1/notifications' => [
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
            '/api/v1/notifications/{notification}/read' => [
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
            '/api/v1/notifications/read-all' => [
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
            '/api/v1/notifications/dispatch' => [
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
            '/api/v1/notifications/{notification}/retry' => [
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
}
