<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking (Web Service Consumption #2)
 * Description: REST Web Service client consuming Module 1 academic catalog endpoints (/api/faculty and /api/programme)
 *              with Bearer auth, X-Request-Id, timestamp, timeouts/retries, and local Eloquent fallback.
 */

namespace App\Services\Integration;

use App\Models\Cohort;
use App\Models\Faculty;
use App\Models\Programme;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log as FrameworkLog;
use Illuminate\Support\Str;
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
    public function listFaculties(?string $requestId = null): array
    {
        if ($this->isHttpEnabled()) {
            $remote = $this->fetchFacultiesViaHttp($requestId);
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
    public function verifyFacultyExists(int $facultyId, ?string $requestId = null): ?array
    {
        if ($facultyId <= 0) {
            return null;
        }

        if ($this->isHttpEnabled()) {
            $remoteFaculties = $this->fetchFacultiesViaHttp($requestId);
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
    public function verifyCohortExists(int $cohortId, ?string $requestId = null): ?array
    {
        if ($cohortId <= 0) {
            return null;
        }

        if ($this->isHttpEnabled()) {
            $remoteProgrammes = $this->fetchProgrammesViaHttp($requestId);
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

    private function isHttpEnabled(): bool
    {
        return (bool) config('audit_user.integration.catalog_http_enabled', false);
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function fetchFacultiesViaHttp(?string $requestId): ?array
    {
        $payload = $this->getJson('/api/faculty', $requestId);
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
    private function fetchProgrammesViaHttp(?string $requestId): ?array
    {
        $payload = $this->getJson('/api/programme', $requestId);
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
    private function getJson(string $path, ?string $requestId): ?array
    {
        $baseUrl = rtrim((string) config('audit_user.integration.catalog_base_url', 'http://127.0.0.1:8000'), '/');
        if ($baseUrl === '') {
            return null;
        }

        $url = $baseUrl.'/'.ltrim($path, '/');
        $correlationId = ($requestId !== null && trim($requestId) !== '') ? trim($requestId) : (string) Str::uuid();
        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');

        try {
            $response = $this->buildClient($correlationId, $timestamp)->get($url, [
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
                'url' => $url,
                'request_id' => $correlationId,
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    private function buildClient(string $requestId, string $timestamp): PendingRequest
    {
        $timeout = (int) config('attendchain.integration.http_timeout_seconds', 5);
        $retries = (int) config('attendchain.integration.http_retry_times', 2);
        $token = (string) (config('audit_user.integration.catalog_bearer_token')
            ?: config('attendchain.integration.internal_api_token', ''));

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
}
