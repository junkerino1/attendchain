<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Exceptions\AttendanceCheckInFailure;
use Illuminate\Http\Request;

class AttendanceDeviceGuard
{
    /** @var list<string> */
    private const DESKTOP_PLATFORMS = [
        'windows',
        'macos',
        'mac os x',
        'linux',
        'chrome os',
        'chromeos',
        'chromium os',
        'cros',
        'ubuntu',
        'debian',
        'fedora',
        'freebsd',
        'openbsd',
    ];

    /**
     * Reject non-phone check-in requests when mobile-only check-in is enabled.
     */
    public function assertPhone(Request $request): void
    {
        if (! (bool) config('attendance.mobile_only_check_in', true)) {
            return;
        }

        if (! $this->isPhone($request)) {
            throw new AttendanceCheckInFailure('MOBILE_DEVICE_REQUIRED');
        }
    }

    /**
     * Fail-closed phone check using Client Hints and User-Agent signatures.
     */
    public function isPhone(Request $request): bool
    {
        $secChMobile = trim((string) $request->header('Sec-CH-UA-Mobile', ''));
        if ($secChMobile === '?0') {
            return false;
        }

        $secChPlatform = strtolower(trim(trim((string) $request->header('Sec-CH-UA-Platform', '')), "\"'"));
        if ($secChPlatform !== '' && in_array($secChPlatform, self::DESKTOP_PLATFORMS, true)) {
            return false;
        }

        $userAgent = trim((string) $request->userAgent());
        if ($userAgent === '') {
            return false;
        }

        // Reject bots, CLI clients, headless browsers, and default HTTP test agents.
        if (preg_match('/(?:\bjava\/|\b(?:curl|wget|postmanruntime|insomnia|python-requests|python-urllib|httpx|aiohttp|node-fetch|undici|axios|go-http-client|okhttp|headlesschrome|phantomjs|puppeteer|playwright|selenium|symfony|guzzlehttp|googlebot|bingbot|applebot|yandexbot|bot|crawler|spider)\b)/i', $userAgent) === 1) {
            return false;
        }

        // Reject tablets.
        if (preg_match('/\b(ipad|tablet|playbook|kindle|silk|nexus\s*(7|9|10)|sm-[txp][0-9]+|gt-p[0-9]+|mediapad|lenovo\s*tab|pixel\s*tablet)\b/i', $userAgent) === 1) {
            return false;
        }

        // Reject desktop Windows unless Windows Phone / IEMobile is indicated.
        if (preg_match('/\bwindows\s+nt\b/i', $userAgent) === 1
            && preg_match('/\b(windows\s+phone|iemobile)\b/i', $userAgent) !== 1
        ) {
            return false;
        }

        // Reject desktop macOS / X11 / ChromeOS / x86_64 signatures without rejecting iPhone's "like Mac OS X".
        if (preg_match('/\b(macintosh|intel\s+mac\s+os\s+x|ppc\s+mac\s+os\s+x|x11|cros|ubuntu|win64|wow64|x86_64)\b/i', $userAgent) === 1) {
            return false;
        }

        // Android tablets omit the "Mobile" token (allow known phone-only Android browsers).
        $hasAndroid = preg_match('/\bandroid\b/i', $userAgent) === 1;
        $hasMobile = preg_match('/\bmobile\b/i', $userAgent) === 1;
        $hasPhoneBrowser = preg_match('/\b(opera\s+mini|opera\s+mobi|fennec)\b/i', $userAgent) === 1;
        if ($hasAndroid && ! $hasMobile && ! $hasPhoneBrowser) {
            return false;
        }

        // Require a positive phone indicator.
        if (preg_match('/\b(iphone|ipod)\b/i', $userAgent) === 1) {
            return true;
        }

        if ($hasAndroid && $hasMobile) {
            return true;
        }

        if (preg_match('/\b(windows\s+phone|iemobile|blackberry|bb10|opera\s+mini|opera\s+mobi|fennec|mobile\s+safari)\b/i', $userAgent) === 1) {
            return true;
        }

        if (preg_match('/\b(harmonyos|openharmony)\b/i', $userAgent) === 1
            && preg_match('/\b(phone|mobile)\b/i', $userAgent) === 1
        ) {
            return true;
        }

        if ($secChMobile === '?1' && in_array($secChPlatform, ['android', 'ios'], true)) {
            return true;
        }

        return false;
    }
}
