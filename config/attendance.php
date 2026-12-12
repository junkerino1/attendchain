<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

return [
    // Explicit opt-in only after M1 confirms how its timezone-less datetimes were stored.
    'academic_time_semantics' => env('M2_ACADEMIC_TIME_SEMANTICS'),
    'display_timezone' => 'Asia/Kuala_Lumpur',
    'early_open_minutes' => 15,
    'late_grace_minutes' => 15,
    'correction_days' => 10,
    // Opening still fails closed until M1 timestamp semantics are explicitly configured.
    'opening_enabled' => true,
    // Real attendance history is the durable outbox; failures never undo committed attendance.
    'audit_delivery_enabled' => (bool) env('M2_AUDIT_DELIVERY_ENABLED', true),
    'leave_http_enabled' => (bool) env('M2_LEAVE_HTTP_ENABLED', true),
    'policy_http_enabled' => (bool) env('M2_POLICY_HTTP_ENABLED', true),
    // M6 REST service URL; distinct from the blockchain node URL.
    'audit_api_url' => env('M2_AUDIT_API_URL'),
    // Existing M6 lookup/anchor/verify routes require an authorised Faculty Admin credential.
    'audit_management_token' => env('M2_AUDIT_MANAGEMENT_TOKEN'),
    // Dedicated HS256 signing secret for 30-second Attendance QR JWTs (must be separate from API_JWT_SECRET and APP_KEY).
    'qr_jwt_secret' => env('ATTENDANCE_QR_JWT_SECRET'),
    'qr_rotation_seconds' => (int) env('ATTENDANCE_QR_ROTATION_SECONDS', 30),
    // Enforce mobile phone-only check-in (reject laptop/desktop/tablet/CLI User-Agent & Client Hints).
    'mobile_only_check_in' => (bool) env('ATTENDANCE_MOBILE_ONLY_CHECK_IN', true),
    // Default class geofence radius in meters; check-ins with distance > radius are silently flagged.
    'geofence_radius_meters' => (float) env('ATTENDANCE_GEOFENCE_RADIUS_METERS', 50),
    // When a class has coordinates configured and a student omits latitude/longitude, silently flag `location_missing`.
    'flag_missing_location' => (bool) env('ATTENDANCE_FLAG_MISSING_LOCATION', true),
    // Test-only credentials: never change the application's default DB connection.
    'mysql_test' => [
        'enabled' => (bool) env('M2_MYSQL_TEST_ENABLED', false),
        'host' => env('M2_MYSQL_TEST_HOST'),
        'port' => env('M2_MYSQL_TEST_PORT', 3306),
        'database' => env('M2_MYSQL_TEST_DATABASE'),
        'username' => env('M2_MYSQL_TEST_USERNAME'),
        'password' => env('M2_MYSQL_TEST_PASSWORD'),
    ],
];
