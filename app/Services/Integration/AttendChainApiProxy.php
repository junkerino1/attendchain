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
use Illuminate\Support\Str;
use RuntimeException;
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
     * Enforce SSRF protection on outbound inter-module URLs.
     *
     * @throws RuntimeException
     */
    public function assertAllowedUrl(string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            throw new RuntimeException('Disallowed outbound integration URL: unable to parse URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException(sprintf('Disallowed outbound integration URL scheme [%s].', $scheme !== '' ? $scheme : 'missing'));
        }

        if (array_key_exists('user', $parts) || array_key_exists('pass', $parts)) {
            throw new RuntimeException('Disallowed outbound integration URL: embedded credentials are prohibited.');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? '')));
        $configuredHosts = config('attendchain.integration.allowed_hosts', ['127.0.0.1', 'localhost']);
        if (! is_array($configuredHosts)) {
            $configuredHosts = ['127.0.0.1', 'localhost'];
        }

        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            $configuredHosts
        ), static fn (string $item): bool => $item !== ''));

        if ($host === '' || ! in_array($host, $allowedHosts, true)) {
            throw new RuntimeException(sprintf('Disallowed outbound integration host [%s].', $host !== '' ? $host : 'empty'));
        }
    }

    /**
     * Strip any embedded userinfo credentials from a URL before logging.
     */
    public function redactUrlCredentials(string $url): string
    {
        $parts = parse_url($url);
        if (is_array($parts) && (array_key_exists('user', $parts) || array_key_exists('pass', $parts))) {
            $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
            $host = $parts['host'] ?? '';
            $port = isset($parts['port']) ? ':'.$parts['port'] : '';
            $path = $parts['path'] ?? '';
            $query = isset($parts['query']) ? '?'.$parts['query'] : '';
            $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

            return $scheme.'[REDACTED]@'.$host.$port.$path.$query.$fragment;
        }

        return (string) preg_replace('/^([a-zA-Z][a-zA-Z0-9+\-.]*:\/\/)([^\/@\s]+)@/', '$1[REDACTED]@', $url);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    public function get(
        string $moduleKey,
        string $endpointKey,
        array $query = [],
        ?string $suffix = null,
        ?string $bearerTokenOverride = null
    ): ?array {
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
            $this->assertAllowedUrl($url);

            $response = $this->client($bearerTokenOverride)->get($url, $query);

            if ($response->successful()) {
                $payload = $response->json();

                return is_array($payload) ? $this->unwrapPayload($payload) : null;
            }

            Log::warning('AttendChainApiProxy non-2xx response', [
                'module' => $moduleKey,
                'url' => $this->redactUrlCredentials($url),
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('AttendChainApiProxy request failed', [
                'module' => $moduleKey,
                'url' => $this->redactUrlCredentials($url),
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function post(
        string $moduleKey,
        string $endpointKey,
        array $payload = [],
        ?string $bearerTokenOverride = null
    ): ?array {
        $baseUrl = rtrim((string) config("attendchain.integration.modules.{$moduleKey}.base_url", ''), '/');
        $path = (string) config("attendchain.integration.modules.{$moduleKey}.endpoints.{$endpointKey}", '');

        if ($baseUrl === '' || $path === '') {
            return null;
        }

        $url = $baseUrl.'/'.ltrim($path, '/');

        try {
            $this->assertAllowedUrl($url);

            $response = $this->client($bearerTokenOverride)->post($url, $payload);

            if ($response->successful()) {
                $json = $response->json();

                return is_array($json) ? $this->unwrapPayload($json) : null;
            }

            Log::warning('AttendChainApiProxy POST non-2xx response', [
                'module' => $moduleKey,
                'url' => $this->redactUrlCredentials($url),
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('AttendChainApiProxy POST failed', [
                'module' => $moduleKey,
                'url' => $this->redactUrlCredentials($url),
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    private function client(?string $bearerTokenOverride = null): PendingRequest
    {
        $token = '';
        if ($bearerTokenOverride !== null && trim($bearerTokenOverride) !== '') {
            $token = trim($bearerTokenOverride);
        } else {
            $configuredToken = trim((string) config('attendchain.integration.internal_api_token', ''));
            if ($configuredToken !== '') {
                $token = $configuredToken;
            } else {
                $token = trim((string) (request()?->bearerToken() ?? ''));
            }
        }

        $pending = Http::acceptJson()
            ->asJson()
            ->withHeaders([
                'X-Request-Id' => $this->resolveOutboundRequestId(),
                'X-Timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            ])
            ->timeout((int) config('attendchain.integration.http_timeout_seconds', 5))
            ->retry((int) config('attendchain.integration.http_retry_times', 2), 100);

        if ($token !== '') {
            $pending = $pending->withToken($token);
        }

        return $pending;
    }

    private function resolveOutboundRequestId(): string
    {
        $req = request();
        $candidate = $req?->header('X-Request-Id');
        if (! is_string($candidate) || trim($candidate) === '') {
            $inputCandidate = $req?->input('request_id');
            $candidate = is_string($inputCandidate) ? $inputCandidate : null;
        }

        if (is_string($candidate)) {
            $cleaned = preg_replace('/[\x00-\x1F\x7F\r\n]+/', '', trim($candidate)) ?? '';
            if ($cleaned !== '') {
                return mb_substr($cleaned, 0, 64);
            }
        }

        return (string) Str::uuid();
    }

    /**
     * Unwrap Module 6/7 StandardApiResponse or ApiEnvelope wrappers while preserving flat JSON payloads.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function unwrapPayload(array $payload): array
    {
        $unwrapped = false;

        if (isset($payload['title'], $payload['desc'], $payload['ip_addr'])
            && array_key_exists('data', $payload)
            && is_array($payload['data'])
        ) {
            $payload = $payload['data'];
            $unwrapped = true;
        } elseif (isset($payload['success'], $payload['message'], $payload['meta'])
            && array_key_exists('data', $payload)
            && is_array($payload['data'])
        ) {
            $payload = $payload['data'];
            $unwrapped = true;
        }

        if ($unwrapped
            && ($payload['status'] ?? null) === 'ok'
            && isset($payload['data'])
            && is_array($payload['data'])
            && count($payload) <= 3
        ) {
            $payload = $payload['data'];
        }

        return $payload;
    }
}
