<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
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
        abort_unless($user !== null && $user->status === UserStatus::Active && $user->role !== null,
            401, 'Attach a valid bearer token.', ['WWW-Authenticate' => 'Bearer']);

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
