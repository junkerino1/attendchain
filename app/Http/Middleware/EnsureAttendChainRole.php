<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 - Secure Coding (RBAC Middleware)
 * Description: Role-Based Access Control middleware verifying the authenticated user's
 *              role via UserAccessGatewayInterface before allowing protected routes.
 */

namespace App\Http\Middleware;

use App\Contracts\Integration\UserAccessGatewayInterface;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAttendChainRole
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        if (
            in_array('internal_service', $allowedRoles, true)
            && $request->attributes->get('attendchain_internal_service') === true
        ) {
            return $next($request);
        }

        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $role = $this->userAccessGateway->resolveRole($user);

        if (! in_array($role, $allowedRoles, true)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Forbidden. Insufficient role privileges.',
                ], 403);
            }

            abort(403, 'Forbidden. Your role does not have access to this portal.');
        }

        $request->attributes->set('attendchain_role', $role);

        return $next($request);
    }
}
