<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Configuration for Module 6 (blockchain ledger adapters, AI log summarizer,
 *              HMAC replay protection, inter-module service clients, rate limits) and Module 7.
 */

return [
    'blockchain' => [
        'driver' => env('ATTENDCHAIN_BLOCKCHAIN_DRIVER', 'embedded'),
        'base_url' => env('ATTENDCHAIN_BLOCKCHAIN_URL', 'http://127.0.0.1:8545'),
        'api_key' => env('ATTENDCHAIN_BLOCKCHAIN_API_KEY', 'attendchain-local-chain-key'),
        'allowed_hosts' => ['127.0.0.1', 'localhost'],
        'timeout_seconds' => (int) env('ATTENDCHAIN_BLOCKCHAIN_TIMEOUT', 5),
        'embedded_ledger_path' => env(
            'ATTENDCHAIN_BLOCKCHAIN_LEDGER_PATH',
            storage_path('app/private/blockchain_ledger.json')
        ),
    ],

    'ai' => [
        'driver' => env('ATTENDCHAIN_AI_DRIVER', 'rule_based'),
        'gemini_api_key' => env('GEMINI_API_KEY', ''),
        'gemini_model' => env('GEMINI_MODEL', 'gemini-2.0-flash'),
        'gemini_base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        'allowed_hosts' => ['generativelanguage.googleapis.com', '127.0.0.1', 'localhost'],
        'timeout_seconds' => (int) env('ATTENDCHAIN_AI_TIMEOUT', 8),
    ],

    'security' => [
        'hmac_secret' => env('ATTENDCHAIN_AUDIT_HMAC_SECRET', ''),
        'replay_window_seconds' => (int) env('ATTENDCHAIN_AUDIT_REPLAY_WINDOW', 300),
        'parent_invite_ttl_minutes' => (int) env('ATTENDCHAIN_PARENT_INVITE_TTL_MINUTES', 60),
        'strict_ifa_tracking' => (bool) env('ATTENDCHAIN_STRICT_IFA_TRACKING', false),
    ],

    'integration' => [
        'notification_http_enabled' => (bool) env('ATTENDCHAIN_MODULE5_HTTP_ENABLED', false),
        'notification_base_url' => env('ATTENDCHAIN_MODULE5_URL', 'http://127.0.0.1:8000'),
        'catalog_http_enabled' => (bool) env('ATTENDCHAIN_MODULE1_HTTP_ENABLED', false),
        'catalog_base_url' => env('ATTENDCHAIN_MODULE1_URL', 'http://127.0.0.1:8000'),
        'catalog_bearer_token' => env('ATTENDCHAIN_MODULE1_BEARER_TOKEN', ''),
        'allowed_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ATTENDCHAIN_INTERNAL_ALLOWED_HOSTS', '127.0.0.1,localhost'))
        ))),
    ],

    'rate_limits' => [
        'audit_read' => 60,
        'audit_write' => 20,
        'audit_verify' => 15,
        'user_read' => 60,
        'user_write' => 15,
        'parent_invite' => 10,
    ],
];
