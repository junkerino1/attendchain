<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Standard API Response Envelope
 * Description: Middleware normalizing all JSON responses and error payloads into the unified
 *              {status, title, desc, ip_addr, timestamp, data} envelope with X-Request-Id tracing.
 */

namespace App\Http\Middleware;

use App\Support\StandardApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StandardApiResponseMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldBypass($request)) {
            return $next($request);
        }

        StandardApiResponse::resolveRequestId($request);

        return self::format($request, $next($request));
    }

    /**
     * Normalize any JSON response (including Laravel validation, auth, rate-limit, and server errors)
     * into the standard envelope while keeping HTTP status codes and headers intact.
     */
    public static function format(Request $request, Response $response): Response
    {
        $requestId = StandardApiResponse::resolveRequestId($request);

        if (! $response->headers->has('X-Request-Id')) {
            $response->headers->set('X-Request-Id', $requestId);
        }

        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $body = $response->getData(true);

        // Never wrap OpenAPI / Swagger specification documents.
        if (is_array($body) && (isset($body['openapi']) || isset($body['swagger']))) {
            return $response;
        }

        // Preserve already-formatted standard envelopes.
        if (StandardApiResponse::isFormatted($body)) {
            return $response;
        }

        if (
            is_array($body)
            && array_key_exists('status', $body)
            && array_key_exists('title', $body)
            && array_key_exists('desc', $body)
            && array_key_exists('ip_addr', $body)
            && array_key_exists('data', $body)
        ) {
            $body['timestamp'] = now()->utc()->format('Y-m-d\TH:i:s\Z');
            $response->setData($body);

            return $response;
        }

        $status = $response->getStatusCode();
        $isSuccessful = $response->isSuccessful();
        $rawMessage = is_array($body) && is_string($body['message'] ?? null)
            ? trim((string) $body['message'])
            : '';

        if (is_array($body)) {
            // Strip framework debug trace fields so internal internals are never leaked.
            unset($body['exception'], $body['file'], $body['line'], $body['trace']);
        }

        $title = self::defaultTitleForStatus($status, $isSuccessful);
        $desc = self::resolveDescription($status, $rawMessage, $isSuccessful);
        $data = self::resolveData($status, $body, $response, $isSuccessful);

        $response->setData([
            'status' => $status,
            'title' => $title,
            'desc' => $desc,
            'ip_addr' => $request->ip() ?? '127.0.0.1',
            'timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'data' => $data,
        ]);

        return $response;
    }

    private static function defaultTitleForStatus(int $status, bool $isSuccessful): string
    {
        return match (true) {
            $status === 200 => 'Request Successful',
            $status === 201 => 'Resource Created',
            $status === 202 => 'Request Accepted',
            $status === 400 => 'Bad Request',
            $status === 401 => 'Unauthorized',
            $status === 403 => 'Forbidden',
            $status === 404 => 'Not Found',
            $status === 405 => 'Method Not Allowed',
            $status === 409 => 'Conflict',
            $status === 422 => 'Validation Failed',
            $status === 429 => 'Too Many Requests',
            $status >= 500 => 'Internal Server Error',
            default => Response::$statusTexts[$status] ?? ($isSuccessful ? 'Request Successful' : 'Request Failed'),
        };
    }

    private static function resolveDescription(int $status, string $rawMessage, bool $isSuccessful): string
    {
        if ($status >= 500) {
            return 'An unexpected internal server error occurred. Please try again later.';
        }

        if ($rawMessage !== '') {
            return $rawMessage;
        }

        return match ($status) {
            200 => 'The request completed successfully.',
            201 => 'The resource was created successfully.',
            400 => 'The request payload or parameters are invalid.',
            401 => 'Authentication is required to access this resource.',
            403 => 'You do not have permission to perform this action.',
            404 => 'The requested resource could not be found.',
            405 => 'The HTTP method is not allowed for this endpoint.',
            409 => 'The request could not be completed due to a conflict.',
            422 => 'The provided input failed validation.',
            429 => 'Rate limit exceeded. Please wait before retrying.',
            default => $isSuccessful
                ? 'The request completed successfully.'
                : (Response::$statusTexts[$status] ?? 'The request could not be processed.'),
        };
    }

    private static function resolveData(int $status, mixed $body, Response $response, bool $isSuccessful): mixed
    {
        if ($status >= 500) {
            return null;
        }

        if ($status === 422) {
            $errors = is_array($body) && isset($body['errors']) ? $body['errors'] : [];

            return ['errors' => $errors];
        }

        if ($status === 429) {
            $retryAfterHeader = $response->headers->get('Retry-After');
            $retryAfter = $retryAfterHeader ?? (is_array($body) ? ($body['retry_after'] ?? null) : null);

            return [
                'retry_after' => is_numeric($retryAfter) ? (int) $retryAfter : ($retryAfter ?? 60),
            ];
        }

        if (! is_array($body)) {
            return $body;
        }

        // Unwrap legacy envelope formats cleanly without double-nesting.
        if (
            array_key_exists('data', $body)
            && array_diff(array_keys($body), ['status', 'success', 'message', 'data', 'meta']) === []
        ) {
            return $body['data'];
        }

        unset($body['message']);

        if ($body === []) {
            return null;
        }

        return $isSuccessful ? $body : $body;
    }

    private function shouldBypass(Request $request): bool
    {
        return $request->is('swagger*')
            || $request->is('*/swagger*')
            || $request->is('api/documentation*')
            || $request->is('docs*');
    }
}
