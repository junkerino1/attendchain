<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance\Strategies;

use App\Contracts\Attendance\AttendanceCheckInStrategy;
use App\Exceptions\AttendanceCheckInFailure;
use App\Models\AttendanceWindow;
use Carbon\CarbonImmutable;
use DomainException;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Throwable;
use UnexpectedValueException;

class QrCheckInStrategy implements AttendanceCheckInStrategy
{
    public const MAX_TOKEN_LENGTH = 2048;

    public const AUDIENCE = 'attendchain-attendance-qr';

    public const PURPOSE = 'attendance_qr';

    public const ALGORITHM = 'HS256';

    public const DEFAULT_ROTATION_SECONDS = 30;

    public function rotationSeconds(): int
    {
        $configured = config('attendance.qr_rotation_seconds', self::DEFAULT_ROTATION_SECONDS);
        $seconds = is_numeric($configured) ? (int) $configured : self::DEFAULT_ROTATION_SECONDS;

        return max(5, min(300, $seconds));
    }

    /**
     * Issue a rolling short-lived HS256 JWT wrapping the window's 6-digit attendance code.
     *
     * @return array{
     *     token: string,
     *     credential: string,
     *     token_type: string,
     *     algorithm: string,
     *     issued_at: string,
     *     expires_at: string,
     *     ttl_seconds: int,
     *     rotation_seconds: int
     * }
     */
    public function issue(AttendanceWindow $window, CarbonImmutable $now): array
    {
        try {
            $code = $window->pin_ciphertext;
        } catch (DecryptException) {
            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
        }

        if (! is_string($code) || preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
        }

        if ($window->scheduled_ends_at === null) {
            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
        }

        $secret = $this->secret();
        $rotation = $this->rotationSeconds();
        $issuedAt = $now->getTimestamp();
        $expires = min($issuedAt + $rotation, $window->scheduled_ends_at->getTimestamp());

        if ($expires <= $issuedAt) {
            throw new AttendanceCheckInFailure('ATTENDANCE_CLOSED');
        }

        $ttl = $expires - $issuedAt;

        $claims = [
            'iss' => (string) config('app.url'),
            'aud' => self::AUDIENCE,
            'purpose' => self::PURPOSE,
            'wid' => (int) $window->id,
            'sid' => (int) $window->class_session_id,
            'code' => $code,
            'pver' => (int) $window->pin_version,
            'cver' => (int) $window->credential_version,
            'iat' => $issuedAt,
            'nbf' => $issuedAt,
            'exp' => $expires,
            'jti' => (string) Str::uuid(),
        ];

        $jwt = JWT::encode($claims, $secret, self::ALGORITHM, null, ['typ' => 'JWT']);

        return [
            'token' => $jwt,
            'credential' => $jwt,
            'token_type' => 'JWT',
            'algorithm' => self::ALGORITHM,
            'issued_at' => CarbonImmutable::createFromTimestampUTC($issuedAt)->toIso8601String(),
            'expires_at' => CarbonImmutable::createFromTimestampUTC($expires)->toIso8601String(),
            'ttl_seconds' => $ttl,
            'rotation_seconds' => $rotation,
        ];
    }

    /**
     * Inspect and cryptographically verify a QR JWT credential.
     *
     * @return array{status: 'valid'|'expired'|'invalid'|'code_only', claims: ?array<string, mixed>}
     */
    public function inspect(string $credential, CarbonImmutable $now): array
    {
        $trimmed = trim($credential);
        if (preg_match('/^[0-9]{6}$/D', $trimmed) === 1) {
            return ['status' => 'code_only', 'claims' => null];
        }

        if ($credential === '' || strlen($credential) > self::MAX_TOKEN_LENGTH) {
            return ['status' => 'invalid', 'claims' => null];
        }

        $parts = explode('.', $credential);
        if (count($parts) !== 3) {
            return ['status' => 'invalid', 'claims' => null];
        }

        foreach ($parts as $segment) {
            if ($segment === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $segment) !== 1) {
                return ['status' => 'invalid', 'claims' => null];
            }
        }

        $header = $this->decodeBase64UrlJson($parts[0]);
        if ($header === null || ($header['alg'] ?? null) !== self::ALGORITHM || ($header['typ'] ?? null) !== 'JWT') {
            return ['status' => 'invalid', 'claims' => null];
        }

        // Let SERVICE_UNAVAILABLE bubble up if signing secret is unconfigured or shared.
        $secret = $this->secret();

        $previousTimestamp = JWT::$timestamp;
        $previousLeeway = JWT::$leeway;
        JWT::$timestamp = $now->getTimestamp();
        JWT::$leeway = 0;

        try {
            $decoded = JWT::decode($credential, new Key($secret, self::ALGORITHM));
            $claims = (array) $decoded;
            $expired = false;
        } catch (ExpiredException $e) {
            $rawSignature = $this->base64UrlDecode($parts[2]);
            $expectedSignature = hash_hmac('sha256', $parts[0].'.'.$parts[1], $secret, true);
            if ($rawSignature === null || ! hash_equals($expectedSignature, $rawSignature)) {
                return ['status' => 'invalid', 'claims' => null];
            }

            $payload = method_exists($e, 'getPayload') ? $e->getPayload() : null;
            $claims = is_object($payload) ? (array) $payload : $this->decodeBase64UrlJson($parts[1]);
            $expired = true;
        } catch (SignatureInvalidException|BeforeValidException|UnexpectedValueException|DomainException|InvalidArgumentException) {
            return ['status' => 'invalid', 'claims' => null];
        } finally {
            JWT::$timestamp = $previousTimestamp;
            JWT::$leeway = $previousLeeway;
        }

        if (! is_array($claims)
            || ($claims['iss'] ?? null) !== (string) config('app.url')
            || ($claims['aud'] ?? null) !== self::AUDIENCE
            || ($claims['purpose'] ?? null) !== self::PURPOSE
            || ! is_int($claims['wid'] ?? null) || $claims['wid'] < 1
            || ! is_int($claims['sid'] ?? null) || $claims['sid'] < 1
            || ! is_int($claims['pver'] ?? null) || $claims['pver'] < 1
            || ! is_int($claims['cver'] ?? null) || $claims['cver'] < 1
            || ! is_string($claims['code'] ?? null) || preg_match('/^[0-9]{6}$/D', $claims['code']) !== 1
            || ! is_string($claims['jti'] ?? null) || $claims['jti'] === '' || strlen($claims['jti']) > 128
            || ! is_int($claims['iat'] ?? null)
            || ! is_int($claims['nbf'] ?? null)
            || ! is_int($claims['exp'] ?? null)
            || $claims['exp'] <= $claims['iat']
            || ($claims['exp'] - $claims['iat']) > $this->rotationSeconds()
        ) {
            return ['status' => 'invalid', 'claims' => null];
        }

        $nowTimestamp = $now->getTimestamp();
        if ($claims['iat'] > $nowTimestamp || $claims['nbf'] > $nowTimestamp) {
            return ['status' => 'invalid', 'claims' => null];
        }

        if ($expired || $nowTimestamp >= $claims['exp']) {
            return ['status' => 'expired', 'claims' => $claims];
        }

        return ['status' => 'valid', 'claims' => $claims];
    }

    /** Lookup hint only; valid()/condition() must authenticate it before any attendance write. */
    public function windowHint(string $credential): ?int
    {
        if ($credential === '' || strlen($credential) > self::MAX_TOKEN_LENGTH) {
            return null;
        }

        $parts = explode('.', $credential);
        if (count($parts) !== 3) {
            return null;
        }

        foreach ($parts as $segment) {
            if ($segment === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $segment) !== 1) {
                return null;
            }
        }

        $header = $this->decodeBase64UrlJson($parts[0]);
        if ($header === null || ($header['alg'] ?? null) !== self::ALGORITHM || ($header['typ'] ?? null) !== 'JWT') {
            return null;
        }

        $payload = $this->decodeBase64UrlJson($parts[1]);
        if ($payload === null || ! is_int($payload['wid'] ?? null) || $payload['wid'] < 1) {
            return null;
        }

        return $payload['wid'];
    }

    /** Only authenticated tokens may distinguish expiry; callers must separately enforce student scope. */
    public function condition(AttendanceWindow $window, string $credential, CarbonImmutable $now): string
    {
        $inspected = $this->inspect($credential, $now);

        if ($inspected['status'] === 'code_only') {
            return 'code_only';
        }

        if ($inspected['status'] === 'invalid' || ! is_array($inspected['claims'])) {
            return 'invalid';
        }

        $claims = $inspected['claims'];

        if ($claims['wid'] !== (int) $window->id || $claims['sid'] !== (int) $window->class_session_id) {
            return 'invalid';
        }

        if ($claims['cver'] > (int) $window->credential_version || $claims['pver'] > (int) $window->pin_version) {
            return 'invalid';
        }

        if ($inspected['status'] === 'expired'
            || $claims['cver'] !== (int) $window->credential_version
            || $claims['pver'] !== (int) $window->pin_version
            || $window->pin_hash === null
        ) {
            return 'expired';
        }

        if (! Hash::check($claims['code'], $window->pin_hash)) {
            return 'invalid';
        }

        return 'valid';
    }

    public function valid(AttendanceWindow $window, string $credential, CarbonImmutable $now): bool
    {
        return $this->condition($window, $credential, $now) === 'valid';
    }

    private function secret(): string
    {
        $raw = config('attendance.qr_jwt_secret');
        if (! is_string($raw)) {
            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
        }

        $secret = trim($raw);
        if ($secret === '') {
            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
        }

        if (preg_match('/^[a-fA-F0-9]{64}$/D', $secret) === 1) {
            $key = (string) hex2bin($secret);
        } elseif (strlen($secret) >= 32) {
            $key = $secret;
        } else {
            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
        }

        // Domain separation: reject secret reuse with the API JWT secret.
        $apiSecret = config('services.api_jwt_secret');
        if (is_string($apiSecret)) {
            $apiTrimmed = trim($apiSecret);
            if ($apiTrimmed !== '') {
                if (hash_equals(strtolower($apiTrimmed), strtolower($secret)) || hash_equals($apiTrimmed, $key)) {
                    throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
                }
                if (preg_match('/^[a-fA-F0-9]{64}$/D', $apiTrimmed) === 1) {
                    $apiBinary = (string) hex2bin($apiTrimmed);
                    if (hash_equals($apiBinary, $key) || hash_equals($apiBinary, $secret)) {
                        throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
                    }
                }
            }
        }

        // Domain separation: reject secret reuse with APP_KEY (raw or base64-decoded).
        $appKey = config('app.key');
        if (is_string($appKey)) {
            $appKeyTrimmed = trim($appKey);
            if ($appKeyTrimmed !== '') {
                if (hash_equals($appKeyTrimmed, $secret) || hash_equals($appKeyTrimmed, $key)) {
                    throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
                }
                if (str_starts_with($appKeyTrimmed, 'base64:')) {
                    $encodedAppKey = substr($appKeyTrimmed, 7);
                    if ($encodedAppKey !== '' && hash_equals($encodedAppKey, $secret)) {
                        throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
                    }
                    $decodedAppKey = base64_decode($encodedAppKey, true);
                    if (is_string($decodedAppKey) && $decodedAppKey !== '') {
                        if (hash_equals($decodedAppKey, $secret) || hash_equals($decodedAppKey, $key)) {
                            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
                        }
                    }
                } elseif (preg_match('/^[a-fA-F0-9]{64}$/D', $appKeyTrimmed) === 1) {
                    $appKeyBinary = (string) hex2bin($appKeyTrimmed);
                    if (hash_equals($appKeyBinary, $key) || hash_equals($appKeyBinary, $secret)) {
                        throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
                    }
                }
            }
        }

        try {
            if (function_exists('app') && app()->bound('encrypter')) {
                $encrypter = app('encrypter');
                if (is_object($encrypter) && method_exists($encrypter, 'getKey')) {
                    $encrypterKey = $encrypter->getKey();
                    if (is_string($encrypterKey) && $encrypterKey !== '') {
                        if (hash_equals($encrypterKey, $secret) || hash_equals($encrypterKey, $key)) {
                            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
                        }
                    }
                }
            }
        } catch (AttendanceCheckInFailure $e) {
            throw $e;
        } catch (Throwable) {
            // Encrypter may fail to boot if app.key is absent or non-standard; config('app.key') was already verified.
        }

        return $key;
    }

    private function base64UrlDecode(string $input): ?string
    {
        if ($input === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $input) !== 1) {
            return null;
        }

        $remainder = strlen($input) % 4;
        if ($remainder === 1) {
            return null;
        }

        $padded = $remainder === 0 ? $input : $input.str_repeat('=', 4 - $remainder);
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        return is_string($decoded) ? $decoded : null;
    }

    /**
     * @return ?array<string, mixed>
     */
    private function decodeBase64UrlJson(string $input): ?array
    {
        $raw = $this->base64UrlDecode($input);
        if ($raw === null) {
            return null;
        }

        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }
}
