<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use UnexpectedValueException;

class ApiJwt
{
    public const TTL_SECONDS = 3600000;

    public function issue(User $user): string
    {
        $now = time();

        // These claims are display hints. Authorization still reads the current user.
        $userNumber = match ($user->role) {
            UserRole::Student => $user->student?->student_number,
            UserRole::Tutor   => $user->tutor?->staff_number,
            UserRole::Admin   => $user->admin?->staff_number,
            default           => null,
        };

        // dd($profile);

        return JWT::encode([
            'iss' => config('app.url'),
            'aud' => 'attendchain-api',
            'sub' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->value,
            'id_number' => $userNumber,
            'iat' => $now,
            'exp' => $now + self::TTL_SECONDS,
        ], $this->secret(), 'HS256');
    }

    public function user(string $token): ?User
    {
        if (strlen($token) > 4096) {
            return null;
        }
        try {
            $claims = JWT::decode($token, new Key($this->secret(), 'HS256'));
        } catch (UnexpectedValueException | \InvalidArgumentException) {
            return null;
        }

        // The database remains authoritative for roles and account status.
        if (($claims->iss ?? null) !== config('app.url') || ($claims->aud ?? null) !== 'attendchain-api'
            || ! is_int($claims->exp ?? null) || ! is_string($claims->sub ?? null)
            || ! preg_match('/^[1-9][0-9]{0,19}$/D', $claims->sub)) {
            return null;
        }

        return User::find($claims->sub);
    }

    private function secret(): string
    {
        $secret = config('services.api_jwt_secret');
        abort_unless(is_string($secret) && preg_match('/^[a-fA-F0-9]{64}$/D', $secret), 503, 'API JWT signing is not configured.');

        return hex2bin($secret);
    }
}
