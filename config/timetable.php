<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

return [
    'days' => [1, 2, 3, 4, 5, 6],
    'start_minute' => 8 * 60,
    'end_minute' => 20 * 60,
    'interval_minutes' => 30,
    'search_limit' => 100000,
    // Key by tutor ID. Periods are [start, end] minute pairs after midnight.
    'tutor_preferences' => [],
    'api_token' => env('TIMETABLE_API_TOKEN'),
];
