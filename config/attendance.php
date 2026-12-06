<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

return [
    // Explicit opt-in only after M1 confirms how its timezone-less datetimes were stored.
    'academic_time_semantics' => env('M2_ACADEMIC_TIME_SEMANTICS'),
    'display_timezone' => 'Asia/Kuala_Lumpur',
    'early_open_minutes' => 15,
    'late_grace_minutes' => 15,
    'correction_days' => 10,
    // The opening foundation stays disabled until the complete check-in/closure workflow exists.
    'opening_enabled' => false,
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
