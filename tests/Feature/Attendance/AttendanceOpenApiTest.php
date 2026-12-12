<?php

/** Author: LIM SHEREEN (2509846) | M2 Swagger route coverage and additive integration checks. */

namespace Tests\Feature\Attendance;

use App\Services\Documentation\AttendanceOpenApiContribution;
use App\Services\Documentation\AttendChainOpenApiBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use LogicException;
use Tests\TestCase;

class AttendanceOpenApiTest extends TestCase
{
    public function test_parent_contract_allows_only_child_scoped_record_reads(): void
    {
        $source = json_decode(file_get_contents(base_path('docs/module2/openapi.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach (['/attendance/records', '/attendance/records/{record}', '/attendance/records/{record}/changes'] as $path) {
            $this->assertContains('parent', $source['paths'][$path]['get']['x-portal-roles']);
        }
        $this->assertNotContains('parent', $source['paths']['/attendance/records/{record}']['patch']['x-portal-roles']);
        $this->assertNotContains('parent', $source['paths']['/attendance/sessions/{session}/roster']['get']['x-portal-roles']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Documentation tests must never open the operational database.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge();
    }

    public function test_all_registered_m2_operations_have_exact_standalone_and_shared_coverage(): void
    {
        $source = json_decode(file_get_contents(base_path('docs/module2/openapi.json')), true, 512, JSON_THROW_ON_ERROR);
        $shared = app(AttendChainOpenApiBuilder::class)->build('http://localhost:8000');
        $expected = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/attendance/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $expected[] = strtolower($method).' /'.$route->uri();
            }
        }
        $actual = [];
        $ids = [];
        foreach ($source['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $key = $method.' /api'.$path;
                $actual[] = $key;
                $integrated = $shared['paths']['/api'.$path][$method];
                $this->assertSame($operation['operationId'], $integrated['operationId'], $key);
                $this->assertSame(['12. Attendance Recording & Verification'], $integrated['tags']);
                $this->assertNotEmpty($operation['summary']);
                $this->assertNotEmpty($operation['description']);
                $this->assertNotEmpty($operation['security']);
                $this->assertNotEmpty($operation['x-portal-roles']);
                $this->assertArrayHasKey('500', $operation['responses']);
                $this->assertNotContains($operation['operationId'], $ids);
                $ids[] = $operation['operationId'];
                preg_match_all('/\{(\w+)\}/', $path, $matches);
                $pathNames = array_column(array_filter($operation['parameters'], fn ($p) => $p['in'] === 'path'), 'name');
                $this->assertEqualsCanonicalizing($matches[1], $pathNames);
            }
        }
        sort($actual);
        sort($expected);
        $this->assertSame($expected, $actual);
        $this->assertCount(25, $actual);
        $sharedAttendance = [];
        foreach ($shared['paths'] as $path => $operations) {
            if (str_starts_with($path, '/api/attendance/')) {
                foreach ($operations as $method => $operation) {
                    $sharedAttendance[] = $method.' '.$path;
                }
            }
        }
        sort($sharedAttendance);
        $this->assertSame($expected, $sharedAttendance);
        $allIds = [];
        foreach ($shared['paths'] as $operations) {
            foreach ($operations as $operation) {
                if (isset($operation['operationId'])) {
                    $allIds[] = $operation['operationId'];
                }
            }
        }
        $this->assertCount(count(array_unique($allIds)), $allIds);
    }

    public function test_m2_references_and_security_resolve_without_changing_existing_definitions(): void
    {
        $base = ['paths' => ['/api/example' => ['get' => ['operationId' => 'existing']]],
            'components' => ['schemas' => ['Example' => ['type' => 'string']], 'securitySchemes' => ['BearerAuth' => ['type' => 'http', 'scheme' => 'bearer']], 'responses' => ['Example' => ['description' => 'Existing']]],
            'tags' => [['name' => 'Existing']]];
        $shared = AttendanceOpenApiContribution::append($base);
        $this->assertSame($base['paths']['/api/example'], $shared['paths']['/api/example']);
        $this->assertSame($base['components']['schemas']['Example'], $shared['components']['schemas']['Example']);
        $this->assertSame($base['components']['responses'], $shared['components']['responses']);
        $this->assertSame($base['tags'][0], $shared['tags'][0]);
        $this->assertSame($base['components']['securitySchemes']['BearerAuth'], $shared['components']['securitySchemes']['BearerAuth']);
        $walk = function ($node) use (&$walk, $shared): void {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['$ref'])) {
                $target = $shared;
                foreach (explode('/', substr($node['$ref'], 2)) as $segment) {
                    $this->assertArrayHasKey($segment, $target, $node['$ref']);
                    $target = $target[$segment];
                }
            }
            foreach ($node as $value) {
                $walk($value);
            }
        };
        $walk($shared);
        $this->assertSame([['M2InternalServiceAuth' => []]], $shared['paths']['/api/attendance/excuse-from-leave']['post']['security']);
        $this->assertSame(['internal_service'], $shared['paths']['/api/attendance/excuse-from-leave']['post']['x-portal-roles']);
        $central = $shared['paths']['/api/attendance/check-ins']['post'];
        $this->assertSame([['BearerAuth' => []]], $central['security']);
        $this->assertSame('qr', $central['requestBody']['content']['application/json']['examples']['QR JWT check-in']['value']['method']);
        $this->assertSame('string', $central['requestBody']['content']['application/json']['schema']['properties']['credential']['type']);
        $this->assertSame(2048, $central['requestBody']['content']['application/json']['schema']['properties']['credential']['maxLength']);
        $cancel = $shared['paths']['/api/attendance/records/{record}/cancel']['post'];
        $this->assertSame('attendance.records.cancel', $cancel['operationId']);
        $this->assertSame(['tutor'], $cancel['x-portal-roles']);
    }

    public function test_duplicate_registration_is_rejected_instead_of_overwriting(): void
    {
        $document = app(AttendChainOpenApiBuilder::class)->build('http://localhost:8000');
        $this->expectException(LogicException::class);
        AttendanceOpenApiContribution::append($document);
    }

    public function test_swagger_http_document_contains_m2_and_authentication_errors_keep_the_documented_envelope(): void
    {
        $this->get('/swagger')->assertOk()->assertSee('/swagger/swagger.json', false);
        $this->getJson('/swagger/swagger.json')->assertOk()->assertJsonPath('paths./api/attendance/check-ins.post.operationId', 'attendance.check-ins');
        $this->getJson('/api/attendance/my-overview')->assertUnauthorized()->assertJsonStructure(['status', 'success', 'message', 'data', 'meta' => ['timestamp']]);
        $this->withToken('illustrative-invalid-token')->getJson('/api/attendance/my-records')->assertUnauthorized();
    }
}
