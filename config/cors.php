<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 API CORS Configuration
 * Description: Allows cross-origin API requests from the standalone React/Vite frontend (IP-frontend).
 */

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'swagger/v1/swagger.json'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'ATTENDCHAIN_CORS_ALLOWED_ORIGINS',
            'http://localhost:3000,http://127.0.0.1:3000,http://localhost:5173,http://127.0.0.1:5173'
        ))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Content-Disposition'],

    'max_age' => 0,

    'supports_credentials' => false,
];
