<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use stdClass;
use UnexpectedValueException;

class GoogleIdentity
{
    public function verify(string $credential): stdClass
    {
        $client = config('services.google.client_id');
        abort_unless(is_string($client) && $client !== '', 503, 'Google sign-in is not configured.');
        $keys = Cache::get('google-sign-in-keys');
        if (! is_array($keys)) {
            try {
                $response = Http::timeout(5)->withOptions(['allow_redirects' => false])
                    ->get('https://www.googleapis.com/oauth2/v1/certs');
            } catch (ConnectionException) {
                abort(503, 'Google sign-in is temporarily unavailable.');
            }
            $keys = $response->json();
            abort_unless($response->successful() && is_array($keys) && $keys !== [], 503, 'Google sign-in is temporarily unavailable.');
            if (preg_match('/max-age=(\d+)/i', $response->header('Cache-Control') ?? '', $matches)) {
                $ttl = min(3600, (int) $matches[1] - (int) $response->header('Age'));
                if ($ttl > 0) {
                    Cache::put('google-sign-in-keys', $keys, $ttl);
                }
            }
        }
        try {
            $claims = JWT::decode($credential, array_map(fn ($pem) => new Key($pem, 'RS256'), $keys));
        } catch (UnexpectedValueException | \InvalidArgumentException | \DomainException) {
            abort(401, 'Invalid Google credential.');
        }
        abort_unless(in_array($claims->iss ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
            && ($claims->aud ?? null) === $client && ($claims->azp ?? $client) === $client
            && is_int($claims->exp ?? null) && ($claims->email_verified ?? false) === true
            && is_string($claims->sub ?? null) && $claims->sub !== '' && strlen($claims->sub) <= 255
            && is_string($claims->email ?? null) && filter_var($claims->email, FILTER_VALIDATE_EMAIL),
            401, 'Invalid Google credential.');

        return $claims;
    }
}
