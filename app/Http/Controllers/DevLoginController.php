<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\ApiJwt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DevLoginController extends Controller
{
    /** Issue a test JWT for an existing account without linking a Google identity. */
    public function devLogin(Request $request, ApiJwt $jwt): JsonResponse
    {
        $input = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $user = User::where('email', $input['email'])->first();
        abort_unless($user && $user->status === UserStatus::Active && $user->role !== null,
            403, 'No active account with a role is available for this email.');

        return response()->json([
            'message' => 'Development sign-in successful.',
            'access_token' => $jwt->issue($user),
            'token_type' => 'Bearer',
            'expires_in' => ApiJwt::TTL_SECONDS,
            'user' => $user->only(['id', 'name', 'email', 'role']),
        ])->header('Cache-Control', 'no-store');
    }
}
