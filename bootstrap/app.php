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

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(ApiEnvelope::class);
        $middleware->alias([
            'attendchain.api' => AuthenticateAttendChainApi::class,
            'attendchain.role' => EnsureAttendChainRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->respond(fn ($response) => ApiEnvelope::format($response));
    })->create();
