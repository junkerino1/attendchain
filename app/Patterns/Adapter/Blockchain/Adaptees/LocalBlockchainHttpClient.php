<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Object Adapter Adaptee encapsulating HTTP communication with the local
 *              Node.js blockchain microservice with strict SSRF host/scheme allowlisting.
 */

namespace App\Patterns\Adapter\Blockchain\Adaptees;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class LocalBlockchainHttpClient
{
    /**
     * Submit an audit digest to the local blockchain microservice to mine a new block.
     *
     * @param  array<string, mixed>  $recordMeta
     * @return array<string, mixed>
     */
    public function mineRecord(
        string $recordDigest,
        ?string $prevRef = null,
        array $recordMeta = [],
        ?string $requestId = null,
        ?string $emittedAt = null
    ): array {
        $url = $this->buildValidatedUrl('/api/v1/chain/mine');

        $payload = [
            'record_digest' => $recordDigest,
            'prev_ref' => $prevRef ?: str_repeat('0', 64),
            'origin_service' => 'attendchain-audit-module6',
            'record_meta' => $recordMeta,
            'request_id' => $requestId ?: (string) Str::uuid(),
            'emitted_at' => $emittedAt ?: now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];

        $response = $this->httpClient()->post($url, $payload);

        if (! $response->successful()) {
            throw new RuntimeException(
                sprintf('Local blockchain mine request failed with HTTP %d.', $response->status())
            );
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Local blockchain mine response was not valid JSON.');
        }

        return $json;
    }

    /**
     * Fetch a single block record from the local blockchain microservice by block hash.
     *
     * @return array<string, mixed>|null
     */
    public function fetchBlockByHash(string $blockHash): ?array
    {
        if (! preg_match('/^[a-fA-F0-9_-]{8,128}$/', $blockHash)) {
            throw new RuntimeException('Invalid blockchain block hash format.');
        }

        $url = $this->buildValidatedUrl('/api/v1/chain/blocks/'.rawurlencode($blockHash));
        $response = $this->httpClient()->get($url);

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                sprintf('Local blockchain block lookup failed with HTTP %d.', $response->status())
            );
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    /**
     * Query the local blockchain microservice health endpoint via GET /api/v1/chain/health.
     *
     * @return array<string, mixed>
     */
    public function checkHealth(): array
    {
        $url = $this->buildValidatedUrl('/api/v1/chain/health');
        $response = $this->httpClient()->get($url);

        if (! $response->successful()) {
            throw new RuntimeException(
                sprintf('Local blockchain health check failed with HTTP %d.', $response->status())
            );
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Local blockchain health response was not valid JSON.');
        }

        return $json;
    }

    /**
     * Validate full remote chain integrity via GET /api/v1/chain/validate.
     *
     * @return array<string, mixed>
     */
    public function validateRemoteChain(): array
    {
        $url = $this->buildValidatedUrl('/api/v1/chain/validate');
        $response = $this->httpClient()->get($url);

        if (! $response->successful()) {
            throw new RuntimeException(
                sprintf('Local blockchain chain validation failed with HTTP %d.', $response->status())
            );
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Local blockchain validation response was not valid JSON.');
        }

        return $json;
    }

    /**
     * Build endpoint URL and enforce SSRF scheme and host allowlist checks.
     */
    public function buildValidatedUrl(string $path): string
    {
        $baseUrl = rtrim((string) config('audit_user.blockchain.base_url', 'http://127.0.0.1:8545'), '/');
        $fullUrl = $baseUrl.'/'.ltrim($path, '/');

        $this->assertAllowedEndpoint($fullUrl);

        return $fullUrl;
    }

    /**
     * Reject non-HTTP(S) schemes, URL credentials, and hosts outside the configured allowlist.
     */
    public function assertAllowedEndpoint(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new RuntimeException('Malformed blockchain service URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Blockchain endpoint scheme is not permitted.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Credentials in blockchain endpoint URL are not permitted.');
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $rawAllowedHosts = config('audit_user.blockchain.allowed_hosts', ['127.0.0.1', 'localhost']);
        $allowedHostsList = is_array($rawAllowedHosts)
            ? $rawAllowedHosts
            : explode(',', (string) $rawAllowedHosts);
        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            $allowedHostsList
        )));

        if ($host === '' || ! in_array($host, $allowedHosts, true)) {
            throw new RuntimeException(sprintf('Blockchain endpoint host "%s" is blocked by SSRF allowlist.', $host));
        }
    }

    private function httpClient(): PendingRequest
    {
        $apiKey = (string) config('audit_user.blockchain.api_key', '');
        $timeout = max(1, (int) config('audit_user.blockchain.timeout_seconds', 5));

        return Http::acceptJson()
            ->asJson()
            ->withoutRedirecting()
            ->timeout($timeout)
            ->withHeaders([
                'X-Blockchain-Api-Key' => $apiKey,
            ]);
    }
}
