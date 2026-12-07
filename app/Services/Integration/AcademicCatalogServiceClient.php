<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking (Web Service Consumption #2)
 * Description: REST Web Service client consuming Module 1 academic catalog endpoints (/api/faculty and /api/programme)
 *              with strict SSRF allowlist validation, Bearer auth forwarding, X-Request-Id, timestamp,
 *              timeouts/retries, and local Eloquent fallback.
 */

namespace App\Services\Integration;

use App\Models\Cohort;
use App\Models\Faculty;
use App\Models\Programme;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log as FrameworkLog;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class AcademicCatalogServiceClient
{
    private string $lastSource = 'local_eloquent';

    public function lastSource(): string
    {
        return $this->lastSource;
    }

    /**
     * List all faculties via Module 1 REST API when enabled, falling back to local Eloquent.
     *
     * @return list<array<string, mixed>>
     */
    public function listFaculties(?string $requestId = null, ?string $callerBearerToken = null): array
    {
        if ($this->isHttpEnabled()) {
            $remote = $this->fetchFacultiesViaHttp($requestId, $callerBearerToken);
            if ($remote !== null) {
                $this->lastSource = 'module1_http';

                return $remote;
            }
        }

        $this->lastSource = 'local_eloquent';

        return Faculty::query()
            ->orderBy('name')
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(static fn (Faculty $faculty): array => [
                'id' => (int) $faculty->id,
                'code' => (string) $faculty->code,
                'name' => (string) $faculty->name,
                'source' => 'local_eloquent',
            ])
            ->values()
            ->all();
    }

    /**
     * Verify whether a faculty exists via Module 1 REST API (GET /api/faculty) with Eloquent fallback.
     *
     * @return array<string, mixed>|null
     */
    public function verifyFacultyExists(int $facultyId, ?string $requestId = null, ?string $callerBearerToken = null): ?array
    {
        if ($facultyId <= 0) {
            return null;
        }

        if ($this->isHttpEnabled()) {
            $remoteFaculties = $this->fetchFacultiesViaHttp($requestId, $callerBearerToken);
            if ($remoteFaculties !== null) {
                $this->lastSource = 'module1_http';

                foreach ($remoteFaculties as $faculty) {
                    if ((int) ($faculty['id'] ?? 0) === $facultyId) {
                        return $faculty;
                    }
                }

                return null;
            }
        }

        $this->lastSource = 'local_eloquent';

        $faculty = Faculty::query()->find($facultyId);
        if ($faculty === null) {
            return null;
        }

        return [
            'id' => (int) $faculty->id,
            'code' => (string) $faculty->code,
            'name' => (string) $faculty->name,
            'source' => 'local_eloquent',
        ];
    }

    /**
     * Verify whether a cohort exists via Module 1 REST API (GET /api/programme) with Eloquent fallback.
     *
     * @return array<string, mixed>|null
     */
    public function verifyCohortExists(int $cohortId, ?string $requestId = null, ?string $callerBearerToken = null): ?array
    {
        if ($cohortId <= 0) {
            return null;
        }

        if ($this->isHttpEnabled()) {
            $remoteProgrammes = $this->fetchProgrammesViaHttp($requestId, $callerBearerToken);
            if ($remoteProgrammes !== null) {
                $this->lastSource = 'module1_http';

                foreach ($remoteProgrammes as $programme) {
                    $cohorts = $programme['cohorts'] ?? [];
                    if (! is_array($cohorts)) {
                        continue;
                    }

                    foreach ($cohorts as $cohort) {
                        if ((int) ($cohort['id'] ?? 0) === $cohortId) {
                            return [
                                'id' => (int) $cohort['id'],
                                'intake_code' => (string) ($cohort['intake_code'] ?? ''),
                                'programme_id' => isset($programme['id']) ? (int) $programme['id'] : null,
                                'programme_code' => (string) ($programme['code'] ?? ''),
                                'programme_name' => (string) ($programme['name'] ?? ''),
                                'faculty_code' => (string) ($programme['faculty']['code'] ?? ''),
                                'source' => 'module1_http',
                            ];
                        }
                    }
                }

                return null;
            }
        }

        $this->lastSource = 'local_eloquent';

        $cohort = Cohort::query()
            ->with(['programme.faculty'])
            ->find($cohortId);

        if ($cohort === null) {
            return null;
        }

        /** @var Programme|null $programme */
        $programme = $cohort->programme;

        return [
            'id' => (int) $cohort->id,
            'intake_code' => (string) $cohort->intake_code,
            'programme_id' => $programme !== null ? (int) $programme->id : null,
            'programme_code' => (string) ($programme?->code ?? ''),
            'programme_name' => (string) ($programme?->name ?? ''),
            'faculty_code' => (string) ($programme?->faculty?->code ?? ''),
            'source' => 'local_eloquent',
        ];
    }

    /**
     * List normalized cohort options from the local academic catalog (Cohort -> Programme -> Faculty).
     *
     * @return list<array<string, mixed>>
     */
    public function listCohorts(?string $bearerToken = null): array
    {
        $this->lastSource = 'local_eloquent';

        return Cohort::query()
            ->with(['programme.faculty'])
            ->orderBy('intake_code')
            ->orderBy('id')
            ->get()
            ->map(static function (Cohort $cohort): array {
                /** @var Programme|null $programme */
                $programme = $cohort->programme;
                $faculty = $programme?->faculty;

                $intakeCode = (string) $cohort->intake_code;
                $programmeCode = (string) ($programme?->code ?? '');
                $programmeName = (string) ($programme?->name ?? '');
                $facultyId = $programme?->faculty_id !== null
                    ? (int) $programme->faculty_id
                    : ($faculty !== null ? (int) $faculty->id : null);
                $facultyCode = (string) ($faculty?->code ?? '');

                $label = match (true) {
                    $programmeCode !== '' && $facultyCode !== '' => sprintf('%s · %s (%s)', $programmeCode, $intakeCode, $facultyCode),
                    $programmeCode !== '' => sprintf('%s · %s', $programmeCode, $intakeCode),
                    $facultyCode !== '' => sprintf('%s (%s)', $intakeCode, $facultyCode),
                    default => $intakeCode,
                };

                return [
                    'id' => (int) $cohort->id,
                    'intake_code' => $intakeCode,
                    'programme_id' => $programme !== null ? (int) $programme->id : null,
                    'programme_code' => $programmeCode,
                    'programme_name' => $programmeName,
                    'faculty_id' => $facultyId,
                    'faculty_code' => $facultyCode,
                    'label' => $label,
                    'source' => 'local_eloquent',
                ];
            })
            ->sortBy(static fn (array $item): array => [
                (string) ($item['programme_code'] ?? ''),
                (string) ($item['intake_code'] ?? ''),
                (int) ($item['id'] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Reject non-HTTP(S) schemes, embedded URL credentials, and hosts outside the SSRF allowlist.
     *
     * @throws RuntimeException
     */
    public function assertSafeCatalogUrl(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new RuntimeException('Malformed academic catalog service URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Academic catalog endpoint scheme is not permitted.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Credentials in academic catalog endpoint URL are not permitted.');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? '')));
        $allowedHosts = array_values(array_filter(
            array_map(
                static fn (mixed $item): string => strtolower(trim((string) $item)),
                (array) config('audit_user.integration.allowed_hosts', ['127.0.0.1', 'localhost'])
            ),
            static fn (string $item): bool => $item !== ''
        ));

        if ($host === '' || ! in_array($host, $allowedHosts, true)) {
            throw new RuntimeException(sprintf('Academic catalog endpoint host "%s" is blocked by SSRF allowlist.', $host));
        }
    }

    /**
     * Check whether the provided academic catalog endpoint URL passes strict SSRF validation.
     */
    public function isAllowedUrl(string $url): bool
    {
        try {
            $this->assertSafeCatalogUrl($url);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    private function isHttpEnabled(): bool
    {
        return (bool) config('audit_user.integration.catalog_http_enabled', false);
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function fetchFacultiesViaHttp(?string $requestId, ?string $callerBearerToken = null): ?array
    {
        $payload = $this->getJson('/api/faculty', $requestId, $callerBearerToken);
        if ($payload === null) {
            return null;
        }

        $items = $payload['data']['faculties'] ?? $payload['faculties'] ?? null;
        if (! is_array($items)) {
            return null;
        }

        $normalized = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['id'])) {
                continue;
            }

            $normalized[] = [
                'id' => (int) $item['id'],
                'code' => (string) ($item['code'] ?? ''),
                'name' => (string) ($item['name'] ?? ''),
                'source' => 'module1_http',
            ];
        }

        return $normalized;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function fetchProgrammesViaHttp(?string $requestId, ?string $callerBearerToken = null): ?array
    {
        $payload = $this->getJson('/api/programme', $requestId, $callerBearerToken);
        if ($payload === null) {
            return null;
        }

        $items = $payload['data']['programmes'] ?? $payload['programmes'] ?? null;
        if (! is_array($items)) {
            return null;
        }

        return array_values(array_filter($items, 'is_array'));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getJson(string $path, ?string $requestId, ?string $callerBearerToken = null): ?array
    {
        $baseUrl = rtrim((string) config('audit_user.integration.catalog_base_url', 'http://127.0.0.1:8000'), '/');
        if ($baseUrl === '') {
            return null;
        }

        $url = $baseUrl.'/'.ltrim($path, '/');
        $correlationId = ($requestId !== null && trim($requestId) !== '') ? trim($requestId) : (string) Str::uuid();
        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');

        try {
            $this->assertSafeCatalogUrl($url);

            $response = $this->buildClient($correlationId, $timestamp, $callerBearerToken)->get($url, [
                'timestamp' => $timestamp,
            ]);

            if ($response->successful()) {
                $json = $response->json();

                return is_array($json) ? $json : null;
            }

            FrameworkLog::warning('AcademicCatalogServiceClient non-2xx response, falling back to Eloquent.', [
                'url' => $url,
                'status' => $response->status(),
                'request_id' => $correlationId,
            ]);
        } catch (Throwable $exception) {
            FrameworkLog::warning('AcademicCatalogServiceClient HTTP error, falling back to Eloquent.', [
                'url' => $this->redactUrlCredentials($url),
                'request_id' => $correlationId,
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    private function buildClient(string $requestId, string $timestamp, ?string $callerBearerToken = null): PendingRequest
    {
        $timeout = (int) config('attendchain.integration.http_timeout_seconds', 5);
        $retries = (int) config('attendchain.integration.http_retry_times', 2);

        if ($callerBearerToken !== null && trim($callerBearerToken) !== '') {
            $token = trim($callerBearerToken);
        } else {
            $configuredCatalogToken = trim((string) config('audit_user.integration.catalog_bearer_token', ''));
            $token = $configuredCatalogToken !== ''
                ? $configuredCatalogToken
                : trim((string) config('attendchain.integration.internal_api_token', ''));
        }

        $client = Http::acceptJson()
            ->withHeaders([
                'X-Request-Id' => $requestId,
                'X-Timestamp' => $timestamp,
            ])
            ->timeout(max(1, $timeout))
            ->retry(max(1, $retries), 100, throw: false);

        if ($token !== '') {
            $client = $client->withToken($token);
        }

        return $client;
    }

    private function redactUrlCredentials(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || (! isset($parts['user']) && ! isset($parts['pass']))) {
            return $url;
        }

        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';

        return $scheme.'[REDACTED]@'.$host.$port.$path;
    }
}
