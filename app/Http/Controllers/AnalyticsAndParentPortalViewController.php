<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notification Management) — Web Portal UI
 * Description: Serves the self-contained Blade web UI dashboard at /analytics-portal and /parent-portal
 *              with strictly non-secret display metadata (integration mode, feature flags, mail driver,
 *              per-endpoint rate limits, and internal URLs).
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AnalyticsAndParentPortalViewController extends Controller
{
    /**
     * Render the Module 4 & Module 5 portal focused on Academic Analytics & Alert Policies (Tab 1).
     *
     * Never exposes API keys, AWS credentials, JWT/HMAC secrets, tokens, or unauthenticated DB records.
     */
    public function analytics(): View
    {
        return view('analytics.portal', $this->buildViewMetadata('analytics'));
    }

    /**
     * Render the Module 4 & Module 5 portal focused on Parent Monitoring & Link Governance (Tab 2).
     *
     * Never exposes API keys, AWS credentials, JWT/HMAC secrets, tokens, or unauthenticated DB records.
     */
    public function parentPortal(): View
    {
        return view('analytics.portal', $this->buildViewMetadata('parent'));
    }

    /**
     * Assemble strictly non-secret UI metadata from configuration.
     *
     * @return array<string, mixed>
     */
    private function buildViewMetadata(string $initialTab): array
    {
        $configuredRateLimits = config('attendchain.rate_limits', []);
        $safeRateLimits = is_array($configuredRateLimits)
            ? [
                'analytics_read' => (int) ($configuredRateLimits['analytics_read'] ?? 60),
                'analytics_write' => (int) ($configuredRateLimits['analytics_write'] ?? 15),
                'portal_read' => (int) ($configuredRateLimits['portal_read'] ?? 60),
                'notification_write' => (int) ($configuredRateLimits['notification_write'] ?? 20),
            ]
            : [
                'analytics_read' => 60,
                'analytics_write' => 15,
                'portal_read' => 60,
                'notification_write' => 20,
            ];

        $integrationMode = (string) config('attendchain.integration.mode', 'auto');
        $demoFixturesEnabled = (bool) config('attendchain.integration.demo_fixtures', false);
        $module2HttpEnabled = (bool) config('attendchain.integration.modules.attendance.enabled', false);

        $module2LocalAvailable = false;
        try {
            $module2LocalAvailable = Schema::hasTable('attendance_records');
        } catch (Throwable) {
            $module2LocalAvailable = false;
        }

        $module2Mode = $module2HttpEnabled
            ? 'live_http'
            : ($demoFixturesEnabled
                ? 'demo_fixture'
                : ($integrationMode === 'auto' && $module2LocalAvailable ? 'verified_local' : 'unavailable'));

        return [
            'initialTab' => $initialTab,
            'integrationMode' => $integrationMode,
            'demoFixturesEnabled' => $demoFixturesEnabled,
            'module2HttpEnabled' => $module2HttpEnabled,
            'module2LocalAvailable' => $module2LocalAvailable,
            'module2Mode' => $module2Mode,
            'mailDriver' => (string) config('attendchain.mail.mailer', 'log'),
            'rateLimits' => $safeRateLimits,
            'swaggerUrl' => url('/swagger'),
            'auditPortalUrl' => url('/audit-portal'),
            'apiBaseUrl' => url('/api'),
        ];
    }
}
