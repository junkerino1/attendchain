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
        'allowed_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ATTENDCHAIN_BLOCKCHAIN_ALLOWED_HOSTS', '127.0.0.1,localhost'))
        ))),
        'timeout_seconds' => (int) env('ATTENDCHAIN_BLOCKCHAIN_TIMEOUT', 5),
        'embedded_ledger_path' => env(
            'ATTENDCHAIN_BLOCKCHAIN_LEDGER_PATH',
            storage_path('app/private/blockchain_ledger.json')
        ),
    ],

    'auto_audit' => [
        'enabled' => (bool) env('ATTENDCHAIN_AUTO_AUDIT_ENABLED', true),
    ],

    'ai' => [
        // Default to 'gemini' (gracefully falls back to rule-based narrator if GEMINI_API_KEY is empty or unreachable).
        'driver' => env('ATTENDCHAIN_AI_DRIVER', 'gemini'),
        'gemini_api_key' => env('GEMINI_API_KEY', ''),
        'gemini_model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'gemini_fast_model' => env('GEMINI_FAST_MODEL', env('GEMINI_MODEL', 'gemini-3.5-flash-lite')),
        'gemini_fast_thinking_level' => env('GEMINI_FAST_THINKING_LEVEL', 'MINIMAL'),
        'gemini_deep_model' => env('GEMINI_DEEP_MODEL', 'gemma-4-31b-it'),
        'gemini_deep_thinking_level' => env('GEMINI_DEEP_THINKING_LEVEL', 'HIGH'),
        'gemini_enable_google_search' => (bool) env('GEMINI_ENABLE_GOOGLE_SEARCH', true),
        'gemini_base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        'allowed_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ATTENDCHAIN_AI_ALLOWED_HOSTS', 'generativelanguage.googleapis.com,127.0.0.1,localhost'))
        ))),
        'timeout_seconds' => (int) env('ATTENDCHAIN_AI_TIMEOUT', 12),
        'deep_timeout_seconds' => (int) env('ATTENDCHAIN_AI_DEEP_TIMEOUT', 180),
        'max_output_tokens_fast' => (int) env('GEMINI_MAX_OUTPUT_TOKENS_FAST', 320),
        'max_output_tokens_deep' => (int) env('GEMINI_MAX_OUTPUT_TOKENS_DEEP', 2048),
        'retry_times' => (int) env('ATTENDCHAIN_AI_RETRIES', 1),
    ],

    'security' => [
        'hmac_secret' => env('ATTENDCHAIN_AUDIT_HMAC_SECRET', ''),
        'replay_window_seconds' => (int) env('ATTENDCHAIN_AUDIT_REPLAY_WINDOW', 300),
        'parent_invite_ttl_minutes' => (int) env('ATTENDCHAIN_PARENT_INVITE_TTL_MINUTES', 60),
        'strict_ifa_tracking' => (bool) env('ATTENDCHAIN_STRICT_IFA_TRACKING', false),
        'cloudflare_trusted_proxies' => env('ATTENDCHAIN_CLOUDFLARE_TRUSTED_PROXIES', ''),
    ],

    'media' => [
        // Pre-signed S3 URL TTL for user profile pictures (hard-capped at 120 minutes / 2 hours).
        'profile_picture_signed_ttl_minutes' => (int) env('ATTENDCHAIN_PROFILE_PICTURE_SIGNED_TTL_MINUTES', 120),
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
