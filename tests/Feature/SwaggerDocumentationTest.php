<?php

/**
 * Author: Chaw Chun Jia (2509815), Leong Kai Sheng
 * Module: API Documentation (OpenAPI / Swagger UI Feature Tests)
 * Description: Verifies that /swagger and /swagger/swagger.json render cleanly, configure
 *              BearerAuth + collapsed numbered modules, resolve all $ref targets, and cover
 *              every registered route in routes/api.php (including Modules 6 & 7).
 */

namespace Tests\Feature;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SwaggerDocumentationTest extends TestCase
{
    public function test_static_swagger_ui_assets_exist_in_public_vendor(): void
    {
        $assets = [
            'vendor/swagger-ui/swagger-ui.css',
            'vendor/swagger-ui/swagger-ui-bundle.js',
            'vendor/swagger-ui/swagger-ui-standalone-preset.js',
        ];

        foreach ($assets as $asset) {
            $path = public_path($asset);
            $this->assertFileExists($path);
            $this->assertGreaterThan(0, filesize($path));
        }
    }

    public function test_swagger_ui_page_renders_with_collapsed_modules_and_sorted_tags(): void
    {
        $response = $this->get('/swagger');

        $response->assertStatus(200);
        $response->assertSee('AttendChain API Documentation', false);
        $response->assertSee('/swagger/swagger.json', false);
        $response->assertSee('vendor/swagger-ui/swagger-ui-bundle.js', false);
        $response->assertSee('vendor/swagger-ui/swagger-ui.css', false);
        $response->assertSee('docExpansion: "none"', false);
        $response->assertSee('tagsSorter: "alpha"', false);
        $response->assertSee('displayRequestDuration: true', false);
        $response->assertDontSee('demo-admin-token', false);

        $this->get('/api/documentation')->assertRedirect('/swagger');
    }

    public function test_swagger_json_contains_openapi_metadata_bearer_auth_and_valid_refs(): void
    {
        $response = $this->getJson('/swagger/swagger.json');

        $response->assertStatus(200);
        $spec = $response->json();

        $this->assertSame('3.0.3', $spec['openapi'] ?? null);
        $this->assertSame('AttendChain API Documentation', $spec['info']['title'] ?? null);
        $this->assertSame('1.0.0', $spec['info']['version'] ?? null);

        $bearer = $spec['components']['securitySchemes']['BearerAuth'] ?? [];
        $this->assertSame('http', $bearer['type'] ?? null);
        $this->assertSame('bearer', $bearer['scheme'] ?? null);

        $tagNames = array_column($spec['tags'] ?? [], 'name');
        $this->assertSame([
            '01. Timetable & Scheduling',
            '02. Course Staffing & Venues',
            '03. Academic Analytics',
            '04. Alert Policies',
            '05. Parent Monitoring Portal',
            '06. Notification Management',
            '07. Leave Applications',
            '08. Leave Quotas & Policies',
            '09. Class Replacements',
            '10. Blockchain Audit & AI Logging',
            '11. User Management & Parent Linking',
            '12. Attendance Recording & Verification',
        ], $tagNames);

        // Ensure every JSON Schema $ref in paths/components resolves cleanly.
        $json = json_encode($spec, JSON_THROW_ON_ERROR);
        preg_match_all('/#\/components\/(schemas|responses)\/([A-Za-z0-9_]+)/', $json, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $group = $match[1];
            $key = $match[2];
            $this->assertArrayHasKey(
                $key,
                $spec['components'][$group] ?? [],
                "Unresolved OpenAPI reference #/components/{$group}/{$key}"
            );
        }
    }

    public function test_swagger_json_documents_every_registered_api_route(): void
    {
        $spec = $this->getJson('/swagger/swagger.json')->assertStatus(200)->json();
        $paths = $spec['paths'] ?? [];

        $registered = [];

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/') || $uri === 'api/documentation' || str_starts_with($uri, 'api/swagger')) {
                continue;
            }

            $openApiPath = '/' . ltrim($uri, '/');
            $concretePaths = str_ends_with($openApiPath, '/{faculty_code?}')
                ? ['/api/tutor', '/api/tutor/{faculty_code}'] : [$openApiPath];

            foreach ($route->methods() as $httpMethod) {
                $lower = strtolower($httpMethod);
                if (in_array($lower, ['head', 'options'], true)) {
                    continue;
                }

                foreach ($concretePaths as $path) {
                    $registered[$path][$lower] = true;
                    $operation = $paths[$path][$lower] ?? [];
                    $this->assertNotEmpty($operation['tags'] ?? [], "Missing {$httpMethod} {$path}");
                    $this->assertNotEmpty($operation['responses'] ?? []);
                    if ($path === '/api/attendance/excuse-from-leave') {
                        $this->assertSame([], $operation['x-portal-roles']);
                        $this->assertSame([['M2InternalServiceAuth' => []]], $operation['security']);
                    } else {
                        $this->assertNotEmpty($operation['x-portal-roles'] ?? []);
                    }
                    foreach ($operation['x-portal-roles'] as $role) {
                        $this->assertContains($role, ['admin', 'tutor', 'student', 'parent'], "Invalid x-portal-roles entry on {$httpMethod} {$path}");
                    }
                }
            }
        }

        $this->assertSame(['admin', 'student', 'parent'], $paths['/api/users/parent-links']['get']['x-portal-roles'] ?? null);

        foreach ($paths as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                $this->assertTrue($registered[$path][$method] ?? false, "Unregistered {$method} {$path}");
            }
        }
    }
}
