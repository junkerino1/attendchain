<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiEnvelope
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldBypass($request)) {
            return $next($request);
        }

        return self::format($next($request));
    }

    /** Keep the original HTTP status and headers while normalizing the response body. */
    public static function format(Response $response): Response
    {
        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $body = $response->getData(true);
        if (is_array($body) && isset($body['success'], $body['message'], $body['meta']) && array_key_exists('data', $body)) {
            if ($response->getStatusCode() === 403 && is_string($body['message']) && trim($body['message']) === '') {
                $body['message'] = 'Forbidden';
                $response->setData($body);
            }

            return $response;
        }

        // Never wrap OpenAPI/Swagger specification documents.
        if (is_array($body) && (isset($body['openapi']) || isset($body['swagger']))) {
            return $response;
        }

        $status = $response->getStatusCode();
        $success = $response->isSuccessful();
        $message = is_array($body) ? ($body['message'] ?? null) : null;
        if (is_array($body)) {
            // Laravel may include debug details in its exception response.
            unset($body['message'], $body['exception'], $body['file'], $body['line'], $body['trace']);
        }
        if ($status >= 500) {
            $message = 'Internal server error.';
            $body = null;
        }

        $response->setData([
            'status' => $status,
            'success' => $success,
            'message' => (is_string($message) && trim($message) !== '') ? $message : ($success ? ($status === 201 ? 'Created successfully.' : 'Request completed successfully.') : (Response::$statusTexts[$status] ?? 'Request failed.')),
            'data' => $body === [] ? null : $body,
            'meta' => ['timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z')],
        ]);

        return $response;
    }

    /** Determine whether the request should bypass the envelope wrapper. */
    private function shouldBypass(Request $request): bool
    {
        return $request->is('swagger*')
            || $request->is('*/swagger*')
            || $request->is('api/documentation*')
            || $request->is('docs*');
    }
}
