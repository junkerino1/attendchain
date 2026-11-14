<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 - Web Service Consumption
 * Description: HTTP Web Service Proxy (Client) consuming RESTful JSON endpoints exposed by
 *              teammate modules (Modules 1, 2, 3, and 7) with bearer token auth, timeouts, and retries.
 */

namespace App\Services\Integration;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AttendChainApiProxy
{
    public function isModuleHttpEnabled(string $moduleKey): bool
    {
        $mode = (string) config('attendchain.integration.mode', 'auto');

        if ($mode === 'stub') {
            return false;
        }

        if ($mode === 'http') {
            return true;
        }

        return (bool) config("attendchain.integration.modules.{$moduleKey}.enabled", false);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    public function get(string $moduleKey, string $endpointKey, array $query = [], ?string $suffix = null): ?array
    {
        $baseUrl = rtrim((string) config("attendchain.integration.modules.{$moduleKey}.base_url", ''), '/');
        $path = (string) config("attendchain.integration.modules.{$moduleKey}.endpoints.{$endpointKey}", '');

        if ($baseUrl === '' || $path === '') {
            return null;
        }

        $url = $baseUrl.'/'.ltrim($path, '/');
        if ($suffix !== null && $suffix !== '') {
            $url .= '/'.ltrim($suffix, '/');
        }

        try {
            $response = $this->client()->get($url, $query);

            if ($response->successful()) {
                $payload = $response->json();

                return is_array($payload) ? $payload : null;
            }

            Log::warning('AttendChainApiProxy non-2xx response', [
                'module' => $moduleKey,
                'url' => $url,
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('AttendChainApiProxy request failed', [
                'module' => $moduleKey,
                'url' => $url,
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function post(string $moduleKey, string $endpointKey, array $payload = []): ?array
    {
        $baseUrl = rtrim((string) config("attendchain.integration.modules.{$moduleKey}.base_url", ''), '/');
        $path = (string) config("attendchain.integration.modules.{$moduleKey}.endpoints.{$endpointKey}", '');

        if ($baseUrl === '' || $path === '') {
            return null;
        }

        $url = $baseUrl.'/'.ltrim($path, '/');

        try {
            $response = $this->client()->post($url, $payload);

            if ($response->successful()) {
                $json = $response->json();

                return is_array($json) ? $json : null;
            }

            Log::warning('AttendChainApiProxy POST non-2xx response', [
                'module' => $moduleKey,
                'url' => $url,
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('AttendChainApiProxy POST failed', [
                'module' => $moduleKey,
                'url' => $url,
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    private function client(): PendingRequest
    {
        return Http::withToken((string) config('attendchain.integration.internal_api_token'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('attendchain.integration.http_timeout_seconds', 5))
            ->retry((int) config('attendchain.integration.http_retry_times', 2), 100);
    }
}
