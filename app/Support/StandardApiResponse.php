<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Standard API Response Envelope
 * Description: Helper producing consistent JSON API response envelopes containing status,
 *              title, desc, ip_addr, timestamp, data, and an echoed X-Request-Id header.
 */

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

final class StandardApiResponse
{
    /**
     * Build a standardized JSON response envelope.
     *
     * @param  array<string, string>  $headers
     */
    public static function make(
        Request $request,
        int $status,
        string $title,
        string $desc,
        mixed $data = null,
        array $headers = []
    ): JsonResponse {
        $requestId = self::resolveRequestId($request);

        if ($data instanceof JsonResource) {
            $data = $data->resolve($request);
        }

        $payload = [
            'status' => $status,
            'title' => $title,
            'desc' => $desc,
            'ip_addr' => $request->ip() ?? '127.0.0.1',
            'timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'data' => $data,
        ];

        $responseHeaders = array_merge($headers, [
            'X-Request-Id' => $requestId,
        ]);

        return response()->json($payload, $status, $responseHeaders);
    }

    /**
     * Build a 200 OK standardized JSON response.
     *
     * @param  array<string, string>  $headers
     */
    public static function ok(
        Request $request,
        string $title,
        string $desc,
        mixed $data = null,
        array $headers = []
    ): JsonResponse {
        return self::make($request, 200, $title, $desc, $data, $headers);
    }

    /**
     * Build a 201 Created standardized JSON response.
     *
     * @param  array<string, string>  $headers
     */
    public static function created(
        Request $request,
        string $title,
        string $desc,
        mixed $data = null,
        array $headers = []
    ): JsonResponse {
        return self::make($request, 201, $title, $desc, $data, $headers);
    }

    /**
     * Build an error standardized JSON response.
     *
     * @param  array<string, string>  $headers
     */
    public static function error(
        Request $request,
        int $status,
        string $title,
        string $desc,
        mixed $data = null,
        array $headers = []
    ): JsonResponse {
        return self::make($request, $status, $title, $desc, $data, $headers);
    }

    /**
     * Resolve and sanitize the request correlation ID, generating a UUID if absent.
     */
    public static function resolveRequestId(Request $request): string
    {
        $cached = $request->attributes->get('attendchain_request_id');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $candidate = $request->header('X-Request-Id');
        if (! is_string($candidate) || trim($candidate) === '') {
            $inputCandidate = $request->input('request_id');
            $candidate = is_string($inputCandidate) ? $inputCandidate : null;
        }

        if (is_string($candidate)) {
            $cleaned = preg_replace('/[\x00-\x1F\x7F\r\n]+/', '', trim($candidate)) ?? '';
            if ($cleaned !== '') {
                $resolved = mb_substr($cleaned, 0, 64);
                $request->attributes->set('attendchain_request_id', $resolved);

                return $resolved;
            }
        }

        $generated = (string) Str::uuid();
        $request->attributes->set('attendchain_request_id', $generated);

        return $generated;
    }

    /**
     * Check whether an array payload already conforms to the standard envelope structure.
     */
    public static function isFormatted(mixed $payload): bool
    {
        return is_array($payload)
            && array_key_exists('status', $payload)
            && array_key_exists('title', $payload)
            && array_key_exists('desc', $payload)
            && array_key_exists('ip_addr', $payload)
            && array_key_exists('timestamp', $payload)
            && array_key_exists('data', $payload);
    }
}
