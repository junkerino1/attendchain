<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notification Management)
 * Description: Configuration for analytics thresholds, AWS SES notification delivery,
 *              inter-module API proxy integration, and temporary auth/role stubs pending Module 7.
 */

return [
    'analytics' => [
        'default_min_attendance_percentage' => (float) env('ATTENDCHAIN_MIN_ATTENDANCE_PCT', 80.00),
        'default_late_warning_threshold' => (int) env('ATTENDCHAIN_LATE_WARNING_THRESHOLD', 3),
        'default_alert_cooldown_days' => (int) env('ATTENDCHAIN_ALERT_COOLDOWN_DAYS', 7),
    ],

    'leave' => [
        'default_annual_limit' => (int) env('ATTENDCHAIN_LEAVE_ANNUAL_LIMIT', 10),
        'default_medical_limit' => (int) env('ATTENDCHAIN_LEAVE_MEDICAL_LIMIT', 14),
        'default_emergency_limit' => (int) env('ATTENDCHAIN_LEAVE_EMERGENCY_LIMIT', 5),
    ],

    'mail' => [
        // Defaults to MAIL_MAILER from .env ('log' offline, 'ses' for live AWS SES).
        'mailer' => env('ATTENDCHAIN_MAIL_MAILER', env('MAIL_MAILER', 'log')),
        'from_address' => env('MAIL_FROM_ADDRESS', 'noreply@attendchain.tarumt.edu.my'),
        'from_name' => env('MAIL_FROM_NAME', 'AttendChain TAR UMT'),
    ],

    'integration' => [
        /*
        | Integration mode:
        | - 'auto': Uses external module HTTP APIs when enabled, otherwise local Eloquent / deterministic stub gateways.
        | - 'http': Forces inter-module HTTP proxy calls for Modules 1, 2, 3, 7.
        | - 'stub': Uses local Eloquent (Module 1) + deterministic fallback fixtures (Modules 2, 3, 7).
        */
        'mode' => env('ATTENDCHAIN_INTEGRATION_MODE', 'auto'),
        'internal_api_token' => env('ATTENDCHAIN_INTERNAL_API_TOKEN', 'attendchain-internal-dev-token'),
        'http_timeout_seconds' => (int) env('ATTENDCHAIN_API_TIMEOUT', 5),
        'http_retry_times' => (int) env('ATTENDCHAIN_API_RETRIES', 2),

        'modules' => [
            'course_timetable' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE1_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE1_URL', 'http://127.0.0.1:8001'),
                'endpoints' => [
                    'overview' => '/api/v1/academic/overview',
                ],
            ],
            'attendance' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE2_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE2_URL', 'http://127.0.0.1:8002'),
                'endpoints' => [
                    'summary' => '/api/v1/attendance/analytics-summary',
                    'excuse_leave' => '/api/v1/attendance/excuse-from-leave',
                ],
            ],
            'leave' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE3_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE3_URL', 'http://127.0.0.1:8003'),
                'endpoints' => [
                    'trends' => '/api/v1/leaves/analytics-trends',
                    'student_leaves' => '/api/v1/leaves/student',
                ],
            ],
            'user' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE7_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE7_URL', 'http://127.0.0.1:8007'),
                'endpoints' => [
                    'user_role' => '/api/v1/users/role',
                    'parent_links' => '/api/v1/users/parent-links',
                    'verify_parent_link' => '/api/v1/users/parent-links/verify',
                ],
            ],
        ],
    ],

    /*
    | Temporary role & parent-student link mappings used ONLY when Module 7's
    | `roles` / `parent_student_links` tables and API are not yet deployed.
    */
    'demo_auth' => [
        // Map email => role ('faculty_admin', 'tutor', 'student', 'parent')
        'roles' => [
            'admin@tarumt.edu.my' => 'faculty_admin',
            'parent.lim@tarumt.edu.my' => 'parent',
            'parent.tan@tarumt.edu.my' => 'parent',
            'tutor.ong@tarumt.edu.my' => 'tutor',
            'tutor.lim@tarumt.edu.my' => 'tutor',
            'student.wei@tarumt.edu.my' => 'student',
            'student.hui@tarumt.edu.my' => 'student',
            'student.tan@tarumt.edu.my' => 'student',
        ],

        // Map parent email => list of linked student_number values (strict BOLA/IDOR boundary)
        'parent_links' => [
            'parent.lim@tarumt.edu.my' => ['25WMR09801', '25WMR09802'],
            'parent.tan@tarumt.edu.my' => ['25WMR09803'],
        ],

        // Optional static bearer tokens for API testing via curl/Postman/SPA before Sanctum/Google OAuth is wired.
        // Map raw bearer token => user email
        'api_tokens' => [
            'demo-admin-token' => 'admin@tarumt.edu.my',
            'demo-tutor-ong-token' => 'tutor.ong@tarumt.edu.my',
            'demo-tutor-lim-token' => 'tutor.lim@tarumt.edu.my',
            'demo-parent-lim-token' => 'parent.lim@tarumt.edu.my',
            'demo-parent-tan-token' => 'parent.tan@tarumt.edu.my',
            'demo-student-wei-token' => 'student.wei@tarumt.edu.my',
            'demo-student-hui-token' => 'student.hui@tarumt.edu.my',
            'demo-student-tan-token' => 'student.tan@tarumt.edu.my',
        ],
    ],
];
