<?php

/** Author: LIM SHEREEN (2509846) | M2-scoped use of the existing policy HTTP infrastructure. */

namespace App\Services\Attendance;

use App\Services\Integration\AttendChainApiProxy;
use Illuminate\Support\Facades\DB;

class AttendancePolicyHttpProxy extends AttendChainApiProxy
{
    public function isModuleHttpEnabled(string $moduleKey): bool
    {
        return $moduleKey === 'analytics' && (bool) config('attendance.policy_http_enabled', false);
    }

    public function get(string $moduleKey, string $endpointKey, array $query = [], ?string $suffix = null, ?string $bearerTokenOverride = null): ?array
    {
        if ($moduleKey !== 'analytics' || $endpointKey !== 'effective_policy' || DB::transactionLevel() !== 0) {
            return null;
        }
        $url = (string) config('attendchain.integration.modules.analytics.base_url');
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with($url, 'https:') ? 443 : 80);
        if (PHP_SAPI === 'cli-server' && (int) request()->getPort() === $port
            && ($host === request()->getHost() || in_array($host, ['localhost', '127.0.0.1', '::1'], true))) {
            return null;
        }

        return parent::get($moduleKey, $endpointKey, $query, $suffix, $bearerTokenOverride);
    }
}
