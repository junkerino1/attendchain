<?php

/**
 * Updated by: Chaw Chun Jia (2509815)
 * Description: Registers API routing (`routes/api.php`) and AttendChain API/RBAC middleware aliases.
 */

use App\Http\Middleware\AuthenticateAttendChainApi;
use App\Http\Middleware\EnsureAttendChainRole;
use App\Http\Middleware\ApiEnvelope;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(prepend: [ApiEnvelope::class]);
        $middleware->alias([
            'attendchain.api' => AuthenticateAttendChainApi::class,
            'attendchain.role' => EnsureAttendChainRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->is('swagger*') || $request->is('*/swagger*') || $request->is('api/documentation*')) {
                return $response;
            }
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiEnvelope::format($response);
            }
            return $response;
        });
    })->create();
