<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Tests\Feature;

use App\Services\Documentation\VenueOpenApiContribution;
use PHPUnit\Framework\TestCase;

class VenueSwaggerTest extends TestCase
{
    /** Verify the standalone contribution while shared-builder integration awaits approval. */
    public function test_swagger_documents_all_venue_operations(): void
    {
        $spec = VenueOpenApiContribution::append(['paths' => ['/api/other' => ['get' => ['summary' => 'Preserved']]]]);
        $this->assertSame('Preserved', $spec['paths']['/api/other']['get']['summary']);
        foreach (['get', 'post', 'put'] as $method) {
            $op = $spec['paths']['/api/venue'][$method];
            $this->assertSame([['BearerAuth' => []]], $op['security']);
            $this->assertSame(['admin'], $op['x-portal-roles']);
            foreach ([401, 403, 429] as $code) {
                $this->assertArrayHasKey($code, $op['responses']);
            }
        }
        $get = $spec['paths']['/api/venue']['get']['responses'][200]['content']['application/json']['schema'];
        $detail = $spec['paths']['/api/venue/{venue}']['get'];
        $this->assertSame('venue', $detail['parameters'][0]['name']);
        $this->assertSame('integer', $detail['parameters'][0]['schema']['type']);
        $this->assertArrayHasKey(404, $detail['responses']);
        $this->assertSame(['admin'], $detail['x-portal-roles']);
        $venue = $get['properties']['data']['properties']['venues']['items']['properties'];
        $this->assertSame(['available', 'unavailable'], $venue['availability_status']['enum']);
        $this->assertSame(['expired', 'active', 'upcoming'], $venue['unavailabilities']['items']['properties']['status']['enum']);
        foreach (['post', 'put'] as $method) {
            $body = $spec['paths']['/api/venue'][$method]['requestBody']['content']['application/json']['schema'];
            $this->assertSame(['code', 'venue_type', 'capacity', 'access_type'], $body['required']);
            $this->assertSame(['all'], $body['properties']['access_type']['enum']);
            $this->assertArrayHasKey(422, $spec['paths']['/api/venue'][$method]['responses']);
        }
        $closure = $spec['paths']['/api/venue/unavailabilities']['post'];
        $this->assertSame(['code', 'start_at', 'end_at'], $closure['requestBody']['content']['application/json']['schema']['required']);
        $this->assertArrayHasKey(201, $closure['responses']);
        preg_match_all('~#/components/(schemas|responses)/([A-Za-z0-9_]+)~', json_encode($spec), $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $this->assertArrayHasKey($match[2], $spec['components'][$match[1]], 'Unresolved reference '.$match[0]);
        }
    }
}
