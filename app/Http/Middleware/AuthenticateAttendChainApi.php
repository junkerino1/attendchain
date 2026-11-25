<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 - Secure Coding (API Authentication Middleware)
 * Description: Authenticates API requests via active web/test session, bearer user token,
 *              or internal inter-module service token before reaching role/policy checks.
 */

namespace App\Http\Middleware;

use App\Contracts\Integration\UserAccessGatewayInterface;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAttendChainApi
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function handle(Request $request, Closure $next, string $mode = 'user'): Response
    {
        $bearerToken = $request->bearerToken();

        if ($bearerToken !== null && $bearerToken !== '') {
            $internalToken = (string) config('attendchain.integration.internal_api_token', '');
            if ($mode === 'allow_internal_service' && $internalToken !== '' && hash_equals($internalToken, $bearerToken)) {
                $request->attributes->set('attendchain_internal_service', true);

                return $next($request);
            }

            $user = $this->userAccessGateway->resolveUserByBearerToken($bearerToken);
            if ($user === null) {
                return response()->json([
                    'message' => 'Invalid or expired API token.',
                ], 401);
            }

            $request->attributes->set('attendchain_internal_service', false);
            Auth::setUser($user);
            $request->setUserResolver(static fn () => $user);

            return $next($request);
        }

        if (Auth::check() && Auth::user()->getRawOriginal('status') === 'active'
            && \App\Enums\UserRole::tryFrom((string) Auth::user()->getRawOriginal('role'))) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Unauthenticated. Provide an active session or Bearer token.',
        ], 401);
    }
}
