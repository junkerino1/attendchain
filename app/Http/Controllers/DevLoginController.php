<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Enums\UserRole;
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
        abort_unless($user && $user->getRawOriginal('status') === UserStatus::Active->value
            && UserRole::tryFrom((string) $user->getRawOriginal('role')) !== null,
            403, 'No active account with a role is available for this email.');

        // Institutional identifiers belong to the role-specific profile.
        $idNumber = match ($user->role) {
            UserRole::Student => $user->student?->student_number,
            UserRole::Tutor => $user->tutor?->staff_number,
            UserRole::Admin => $user->admin?->staff_number,
            default => null,
        };

        // Students inherit their faculty from their programme; staff profiles link to it directly.
        $facultyCode = match ($user->role) {
            UserRole::Student => $user->student?->cohort?->programme?->faculty?->code,
            UserRole::Tutor => $user->tutor?->faculty?->code,
            UserRole::Admin => $user->admin?->faculty?->code,
            default => null,
        };

        return response()->json([
            'message' => 'Development sign-in successful.',
            'access_token' => $jwt->issue($user),
            'token_type' => 'Bearer',
            'expires_in' => ApiJwt::TTL_SECONDS,
            'user' => $user->only(['id', 'name', 'email', 'role']) + [
                'id_number' => $idNumber,
                'faculty' => $facultyCode,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
