<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Documentation;

final class VenueOpenApiContribution
{
    /** Add accurate venue contracts to the existing Swagger document. */
    public static function append(array $spec): array
    {
        $text = ['type' => 'string'];
        $date = $text + ['format' => 'date-time'];
        $id = ['type' => 'integer'];
        $object = static fn ($fields) => ['type' => 'object', 'properties' => $fields];
        $fields = [
            'code' => $text + ['maxLength' => 30, 'example' => 'A201'],
            'venue_type' => $text + ['enum' => ['hall', 'classroom', 'lab'], 'example' => 'classroom'],
            'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4294967295, 'example' => 30],
            'access_type' => $text + ['enum' => ['all'], 'example' => 'all'],
        ];
        $geoFields = [
            'latitude' => ['type' => 'number', 'nullable' => true, 'minimum' => -90, 'maximum' => 90, 'example' => 3.2162, 'description' => 'Optional venue latitude in decimal degrees (WGS84) for attendance geofencing.'],
            'longitude' => ['type' => 'number', 'nullable' => true, 'minimum' => -180, 'maximum' => 180, 'example' => 101.7266, 'description' => 'Optional venue longitude in decimal degrees (WGS84) for attendance geofencing.'],
            'geofence_radius_meters' => ['type' => 'integer', 'nullable' => true, 'minimum' => 1, 'maximum' => 5000, 'example' => 100, 'description' => 'Optional attendance geofence radius in meters (1-5000).'],
        ];
        $allFields = $fields + $geoFields;
        $reason = $text + ['nullable' => true, 'maxLength' => 255, 'example' => 'Maintenance'];
        $closure = $object(['id' => $id, 'start_at' => $date, 'end_at' => $date, 'reason' => $reason,
            'status' => $text + ['enum' => ['expired', 'active', 'upcoming']]]);
        $venue = $object(['id' => $id] + $allFields + [
            'availability_status' => $text + ['enum' => ['available', 'unavailable']],
            'unavailabilities' => ['type' => 'array', 'items' => $closure],
        ]);
        $payload = $object($allFields) + ['required' => array_keys($fields)];
        $closureFields = ['code' => $fields['code'],
            'start_at' => $text + ['example' => '2027-02-03 10:00:00', 'description' => 'Y-m-d H:i:s in application timezone.'],
            'end_at' => $text + ['example' => '2027-02-03 12:00:00', 'description' => 'Y-m-d H:i:s; must be after start_at.'],
            'reason' => $reason];
        $closurePayload = $object($closureFields) + ['required' => ['code', 'start_at', 'end_at']];
        $envelope = static fn ($data) => $object(['status' => ['type' => 'integer'], 'success' => ['type' => 'boolean'],
            'message' => $text, 'data' => $data, 'meta' => $object(['timestamp' => $date])]);
        $response = static fn ($description, $schema) => ['description' => $description,
            'content' => ['application/json' => ['schema' => $envelope($schema)]]];
        $op = static function ($title, $description, $data, $status = 200, $body = null) use ($response): array {
            $operation = ['tags' => ['02. Course Staffing & Venues'], 'summary' => $title,
                'description' => $description.' Requires an active admin bearer token.',
                'security' => [['BearerAuth' => []]], 'x-portal-roles' => ['admin'],
                'responses' => [$status => $response($title, $data)]];
            foreach ([401 => 'Missing or invalid bearer token', 403 => 'Administrator access required', 429 => 'Rate limit exceeded'] as $code => $message) {
                $operation['responses'][$code] = $response($message, ['type' => 'object', 'nullable' => true]);
            }
            if ($body !== null) {
                $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => $body]]];
                $operation['responses'][422] = $response('Input validation failed; data contains errors keyed by field.', ['type' => 'object', 'additionalProperties' => true]);
            }
            return $operation;
        };
        $mutation = $object(['status' => $text + ['enum' => ['success']],
            'venue' => $object(['id' => $id] + $allFields + ['created_at' => $date, 'updated_at' => $date])]);
        $spec['paths']['/api/venue'] = [
            'get' => $op('List venues and closure availability',
                'Returns all venues ordered by code. Availability is evaluated at as_of from declared closures, not bookings. Start is inclusive and end exclusive. All past, active and upcoming closures are returned; venues without closures have an empty array. Output ISO timestamps are UTC.',
                $object(['as_of' => $date, 'venues' => ['type' => 'array', 'items' => $venue]])),
            'post' => $op('Create a teaching venue', 'Code must be unique. Faculty is not required. Optional geolocation fields (latitude, longitude, geofence_radius_meters) configure attendance geofencing.', $mutation, 201, $payload),
            'put' => $op('Update a venue by code', 'Code must already exist. The four core fields (code, venue_type, capacity, access_type) are required; latitude, longitude, and geofence_radius_meters are optional. Code identifies the venue and is not renamed.', $mutation, 200, $payload),
        ];
        $detail = $op('Get a venue by ID', 'Returns the same closure and availability fields as the venue list. ID must identify an existing venue.',
            $object(['as_of' => $date, 'venue' => $venue]));
        $detail['parameters'] = [['name' => 'venue', 'in' => 'path', 'required' => true,
            'description' => 'Numeric venue ID.', 'schema' => ['type' => 'integer', 'minimum' => 1], 'example' => 1]];
        $detail['responses'][404] = $response('Venue not found', ['type' => 'object', 'nullable' => true]);
        $spec['paths']['/api/venue/{venue}'] = ['get' => $detail];
        $spec['paths']['/api/venue/unavailabilities'] = ['post' => $op('Record a venue closure',
            'Code must identify an existing venue. End must be after start. Reason is optional and nullable.',
            $object(['status' => $text + ['enum' => ['success']], 'unavailability' => $object(['id' => $id] + $closureFields)]),
            201, $closurePayload)];

        return $spec;
    }
}
