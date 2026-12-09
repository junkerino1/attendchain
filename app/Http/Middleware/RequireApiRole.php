<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireApiRole
{
    /** Require the exact authenticated database role for a personal API endpoint. */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        abort_unless($request->user()?->role?->value === $role, 403, ucfirst($role).' access is required.');

        return $next($request);
    }
}
