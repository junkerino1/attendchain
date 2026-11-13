<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $user = is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)
            ? User::where('api_token_hash', hash('sha256', $token))->first() : null;
        abort_unless($user !== null && $user->status === UserStatus::Active && $user->role !== null,
            401, 'A valid bearer token for an active account is required.', ['WWW-Authenticate' => 'Bearer']);

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
