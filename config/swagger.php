<?php

/**
 * Author: Chaw Chun Jia (2509815), Leong Kai Sheng
 * Module: API Documentation (OpenAPI / Swagger UI)
 * Description: Configures Swagger UI and OpenAPI 3.0 specification settings matching
 *              numbered business module grouping, collapsed sections, and Bearer auth.
 */

return [
    'title' => 'AttendChain API Documentation',

    'version' => '1.0.0',

    'route_prefix' => 'swagger',

    'json_path' => '/swagger/swagger.json',

    'ui' => [
        'doc_expansion' => 'none',
        'display_request_duration' => true,
        'tags_sorter' => 'alpha',
        'operations_sorter' => 'method',
        'persist_authorization' => true,
        'filter' => true,
    ],

    'tags' => [
        [
            'name' => '01. Timetable & Scheduling',
            'description' => 'Timetable browsing, draft generation and deletion, slot locking, state activation, holiday declarations, staffing reviews, and dated class replacement/cancellation workflows.',
        ],
        [
            'name' => '02. Course Staffing & Venues',
            'description' => 'Faculties, programmes, academic levels, student group enrolment, courses and offerings, tutor directory and eligibility, offering/class staff assignments, venues, and dated venue closures.',
        ],
        [
            'name' => '03. Academic Analytics',
            'description' => 'Strategy-driven academic attendance overview, filters, turn-up rates, low-attendance risks, leave trends, CSV export, and alert dispatch triggers.',
        ],
        [
            'name' => '04. Alert Policies',
            'description' => 'Configurable global and term-specific attendance warning thresholds and alert cooldown policies.',
        ],
        [
            'name' => '05. Parent Monitoring Portal',
            'description' => 'Strictly scoped parent-student links, attendance summaries, weekly timetables, leave statuses, and parent alerts.',
        ],
        [
            'name' => '06. Notification Management',
            'description' => 'User notification inbox, mark-read endpoints, inter-module dispatch, and failed AWS SES retry actions.',
        ],
        [
            'name' => '07. Leave Applications',
            'description' => 'Student leave applications, role-scoped listings, Faculty Admin approval/rejection, student cancellation, and Module 4/5 integration endpoints.',
        ],
        [
            'name' => '08. Leave Quotas & Policies',
            'description' => 'Term-default leave quota policies, per-student quota ledgers, and student quota & leave balance summaries.',
        ],
        [
            'name' => '09. Class Replacements',
            'description' => 'Tutor class-replacement requests, conflict detection, Faculty Admin approval & replacement session provisioning, rejection, and tutor cancellation.',
        ],
        [
            'name' => '10. Blockchain Audit & AI Logging',
            'description' => 'Tamper-evident SHA-256 hash-chained audit logs, blockchain ledger anchoring & verification, full-chain integrity audits, and prompt-injection-isolated AI compliance summaries (StandardApiResponse envelope with rate limiting and X-Request-Id tracking).',
        ],
        [
            'name' => '11. User Management & Parent Linking',
            'description' => 'Google and local development JWT sign-in, Factory Method role-based user provisioning, profile & lifecycle governance, personal API tokens, login security auditing, canonical role resolution, and single-use CSPRNG SHA-256 parent-student link invitations.',
        ],
        [
            'name' => '12. Attendance Recording & Verification',
            'description' => 'Attendance rosters, verification and the reporting feed used by analytics and the parent portal.',
        ],
    ],
];
