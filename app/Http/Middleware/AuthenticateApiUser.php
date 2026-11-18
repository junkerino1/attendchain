<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\ApiJwt;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiUser
{
    public function __construct(private readonly ApiJwt $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $user = is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)
            ? User::where('api_token_hash', hash('sha256', $token))->first() : ($token ? $this->jwt->user($token) : null);
        // Database roles are authoritative. Do not infer privileges from a profile, JWT role claim,
        // teammate demo config, or the legacy faculty_admin spelling. Unknown values fail closed.
        $role = $user ? UserRole::tryFrom((string) $user->getRawOriginal('role')) : null;
        abort_unless($user !== null && $user->getRawOriginal('status') === UserStatus::Active->value && $role !== null,
            401, 'Attach a valid bearer token.', ['WWW-Authenticate' => 'Bearer']);

        $request->setUserResolver(fn () => $user);
        $request->attributes->set('jk_role', $role->value);

        return $next($request);
    }
}
