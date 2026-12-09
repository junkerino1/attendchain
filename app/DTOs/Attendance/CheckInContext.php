<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\DTOs\Attendance;

use Illuminate\Http\Request;

readonly class CheckInContext
{
    public function __construct(
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?float $accuracyMeters = null,
    ) {}

    /**
     * Build check-in telemetry context from the HTTP request and validated input.
     *
     * Client IP is strictly resolved via Laravel's built-in $request->ip() so
     * upstream middleware remains the single source of truth for real-IP rewriting.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function fromRequest(Request $request, array $validated = []): self
    {
        return new self(
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            latitude: self::optionalFloat($validated, 'latitude'),
            longitude: self::optionalFloat($validated, 'longitude'),
            accuracyMeters: self::optionalFloat($validated, 'location_accuracy_meters'),
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private static function optionalFloat(array $validated, string $key): ?float
    {
        if (! array_key_exists($key, $validated)) {
            return null;
        }

        $value = $validated[$key];
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }
        }

        if (! is_numeric($value)) {
            return null;
        }

        $float = (float) $value;

        return is_finite($float) ? $float : null;
    }
}
