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
        // Defaults to MAIL_MAILER from .env ('log' offline, 'ses-v2' / 'ses' for live AWS SES HTTP API).
        'mailer' => env('ATTENDCHAIN_MAIL_MAILER', env('MAIL_MAILER', 'log')),
        'from_address' => env('MAIL_FROM_ADDRESS', 'attendchain-noreply@samsam123.name.my'),
        'from_name' => env('MAIL_FROM_NAME', 'AttendChain TAR UMT'),
    ],

    'storage' => [
        'attachments_disk' => env('ATTENDCHAIN_ATTACHMENTS_DISK', env('FILESYSTEM_DISK', 'local')),
        'media_disk' => env('ATTENDCHAIN_MEDIA_DISK', env('ATTENDCHAIN_ATTACHMENTS_DISK', env('FILESYSTEM_DISK', 'local'))),
        'max_upload_kb' => (int) env('ATTENDCHAIN_MAX_UPLOAD_KB', 10240),
        'signed_url_ttl_minutes' => (int) env('ATTENDCHAIN_S3_SIGNED_URL_TTL_MINUTES', 120),
        'allowed_image_extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        'allowed_image_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        'allowed_pdf_extensions' => ['pdf'],
        'allowed_pdf_mimes' => ['application/pdf'],
    ],

    'integration' => [
        /*
        | Integration mode:
        | - 'auto': Uses external module HTTP APIs when enabled, otherwise local Eloquent / deterministic stub gateways.
        | - 'http': Forces inter-module HTTP proxy calls for Modules 1, 2, 3, 7.
        | - 'stub': Uses local Eloquent (Module 1) + deterministic fallback fixtures (Modules 2, 3, 7).
        */
        'mode' => env('ATTENDCHAIN_INTEGRATION_MODE', 'auto'),
        'demo_fixtures' => (bool) env('ATTENDCHAIN_DEMO_FIXTURES', false),
        'internal_api_token' => env('ATTENDCHAIN_INTERNAL_API_TOKEN', ''),
        'http_timeout_seconds' => (int) env('ATTENDCHAIN_API_TIMEOUT', 5),
        'http_retry_times' => (int) env('ATTENDCHAIN_API_RETRIES', 2),
        'allowed_hosts' => array_values(array_filter(array_map(
            static fn (string $host): string => strtolower(trim($host)),
            explode(',', (string) env('ATTENDCHAIN_INTERNAL_ALLOWED_HOSTS', '127.0.0.1,localhost'))
        ), static fn (string $host): bool => $host !== '')),

        'modules' => [
            'course_timetable' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE1_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE1_URL', 'http://127.0.0.1:8001'),
                'endpoints' => [
                    'overview' => '/api/academic/overview',
                ],
            ],
            'attendance' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE2_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE2_URL', 'http://127.0.0.1:8002'),
                'endpoints' => [
                    'summary' => '/api/attendance/analytics-summary',
                    'excuse_leave' => '/api/attendance/excuse-from-leave',
                ],
            ],
            'leave' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE3_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE3_URL', 'http://127.0.0.1:8003'),
                'endpoints' => [
                    'trends' => '/api/leaves/analytics-trends',
                    'student_leaves' => '/api/leaves/student',
                ],
            ],
            'analytics' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE4_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE4_URL', 'http://127.0.0.1:8004'),
                'endpoints' => [
                    'effective_policy' => '/api/analytics/policies/effective',
                ],
            ],
            'user' => [
                'enabled' => (bool) env('ATTENDCHAIN_MODULE7_HTTP_ENABLED', false),
                'base_url' => env('ATTENDCHAIN_MODULE7_URL', 'http://127.0.0.1:8007'),
                'endpoints' => [
                    'user_role' => '/api/users/role',
                    'parent_links' => '/api/users/parent-links',
                    'verify_parent_link' => '/api/users/parent-links/verify',
                ],
            ],
        ],
    ],

    'rate_limits' => [
        'analytics_read' => (int) env('ATTENDCHAIN_ANALYTICS_READ_LIMIT', 60),
        'analytics_write' => (int) env('ATTENDCHAIN_ANALYTICS_WRITE_LIMIT', 15),
        'portal_read' => (int) env('ATTENDCHAIN_PORTAL_READ_LIMIT', 60),
        'notification_write' => (int) env('ATTENDCHAIN_NOTIFICATION_WRITE_LIMIT', 20),
    ],

    /*
    | Temporary role & parent-student link mappings used ONLY when Module 7's
    | `roles` / `parent_student_links` tables and API are not yet deployed.
    */
    'demo_auth' => [
        // Map email => role ('faculty_admin', 'tutor', 'student', 'parent')
        'roles' => [
            'admin@tarc.edu.my' => 'faculty_admin',
            'parent.lim@tarc.edu.my' => 'parent',
            'parent.tan@tarc.edu.my' => 'parent',
            'tutor.ong@tarc.edu.my' => 'tutor',
            'tutor.lim@tarc.edu.my' => 'tutor',
            'student.wei@tarc.edu.my' => 'student',
            'student.hui@tarc.edu.my' => 'student',
            'student.tan@tarc.edu.my' => 'student',
        ],

        // Map parent email => list of linked student_number values (strict BOLA/IDOR boundary)
        'parent_links' => [
            'parent.lim@tarc.edu.my' => ['25WMR09801', '25WMR09802'],
            'parent.tan@tarc.edu.my' => ['25WMR09803'],
        ],

        // Optional static bearer tokens for API testing via curl/Postman/SPA before Sanctum/Google OAuth is wired.
        // Map raw bearer token => user email
        'api_tokens' => [
            'demo-admin-token' => 'admin@tarc.edu.my',
            'demo-tutor-ong-token' => 'tutor.ong@tarc.edu.my',
            'demo-tutor-lim-token' => 'tutor.lim@tarc.edu.my',
            'demo-parent-lim-token' => 'parent.lim@tarc.edu.my',
            'demo-parent-tan-token' => 'parent.tan@tarc.edu.my',
            'demo-student-wei-token' => 'student.wei@tarc.edu.my',
            'demo-student-hui-token' => 'student.hui@tarc.edu.my',
            'demo-student-tan-token' => 'student.tan@tarc.edu.my',
        ],
    ],
];
