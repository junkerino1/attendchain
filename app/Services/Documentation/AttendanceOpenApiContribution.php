<?php

/** Author: LIM SHEREEN (2509846) | M2 contribution to the existing shared Swagger document. */

namespace App\Services\Documentation;

use LogicException;

final class AttendanceOpenApiContribution
{
    /** Import the authoritative M2 contract without altering another module's definitions. */
    public static function append(array $document): array
    {
        $source = json_decode(file_get_contents(base_path('docs/module2/openapi.json')), true, 512, JSON_THROW_ON_ERROR);
        $source = self::rewrite($source);
        foreach ($source['paths'] as $path => $operations) {
            $sharedPath = '/api'.$path;
            foreach ($operations as $method => $operation) {
                if (isset($document['paths'][$sharedPath][$method])) {
                    throw new LogicException('Duplicate attendance documentation operation.');
                }
                $document['paths'][$sharedPath][$method] = $operation;
            }
        }
        foreach ($source['components']['schemas'] as $name => $schema) {
            $key = 'M2'.$name;
            if (isset($document['components']['schemas'][$key])) {
                throw new LogicException('Duplicate attendance documentation schema.');
            }
            $document['components']['schemas'][$key] = $schema;
        }
        if (isset($document['components']['securitySchemes']['M2InternalServiceAuth'])) {
            throw new LogicException('Duplicate attendance documentation authentication scheme.');
        }
        $document['components']['securitySchemes']['M2InternalServiceAuth'] = $source['components']['securitySchemes']['M2InternalServiceAuth'];
        $document['tags'] = array_merge($document['tags'], $source['tags']);

        return $document;
    }

    /** Existing BearerAuth is reused; service credentials remain a separate alternative. */
    private static function rewrite(array $node): array
    {
        $result = [];
        foreach ($node as $key => $value) {
            if ($key === '$ref' && is_string($value) && str_starts_with($value, '#/components/schemas/')) {
                $value = str_replace('#/components/schemas/', '#/components/schemas/M2', $value);
            }
            $mappedKey = match ($key) {
                'bearerAuth' => 'BearerAuth', 'attendanceInternalAuth' => 'M2InternalServiceAuth', default => $key,
            };
            // PHP decodes empty JSON maps as arrays; preserve OpenAPI map/example objects.
            if ($value === [] && in_array($key, ['properties', 'value'], true)) {
                $value = (object) [];
            }
            $result[$mappedKey] = is_array($value) ? self::rewrite($value) : $value;
        }

        return $result;
    }
}
