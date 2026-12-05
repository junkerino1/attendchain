<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 & Module 7 - Audit & User Management Portal UI
 * Description: Serves the self-contained Blade web UI dashboard at /audit-portal with strictly
 *              non-secret display metadata (active adapter driver names, rate-limit numbers, and URLs).
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class AuditPortalViewController extends Controller
{
    /**
     * Render the Module 6 & Module 7 Audit and User Management Portal dashboard.
     *
     * Never exposes API keys, HMAC secrets, filesystem paths, tokens, or unauthenticated DB records.
     */
    public function index(): View
    {
        $configuredRateLimits = config('audit_user.rate_limits', []);
        $safeRateLimits = is_array($configuredRateLimits)
            ? [
                'audit_read' => (int) ($configuredRateLimits['audit_read'] ?? 60),
                'audit_write' => (int) ($configuredRateLimits['audit_write'] ?? 20),
                'audit_verify' => (int) ($configuredRateLimits['audit_verify'] ?? 15),
                'user_read' => (int) ($configuredRateLimits['user_read'] ?? 60),
                'user_write' => (int) ($configuredRateLimits['user_write'] ?? 15),
                'parent_invite' => (int) ($configuredRateLimits['parent_invite'] ?? 10),
            ]
            : [
                'audit_read' => 60,
                'audit_write' => 20,
                'audit_verify' => 15,
                'user_read' => 60,
                'user_write' => 15,
                'parent_invite' => 10,
            ];

        return view('audit.portal', [
            'blockchainDriver' => (string) config('audit_user.blockchain.driver', 'embedded'),
            'aiDriver' => (string) config('audit_user.ai.driver', 'rule_based'),
            'rateLimits' => $safeRateLimits,
            'swaggerUrl' => url('/swagger'),
            'apiBaseUrl' => url('/api'),
        ]);
    }
}
