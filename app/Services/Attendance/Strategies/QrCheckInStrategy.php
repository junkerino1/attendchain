<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance\Strategies;

use App\Contracts\Attendance\AttendanceCheckInStrategy;
use App\Models\AttendanceWindow;
use Carbon\CarbonImmutable;

class QrCheckInStrategy implements AttendanceCheckInStrategy
{
    private function signature(string $payload): string
    {
        // Domain separation: this token cannot be interpreted as an M7 JWT or another application token.
        return hash_hmac('sha256', 'M2-QR-v1|'.$payload, app('encrypter')->getKey());
    }

    public function issue(AttendanceWindow $window, CarbonImmutable $now): array
    {
        $bucket = intdiv($now->getTimestamp(), 30);
        $expires = min(($bucket + 1) * 30, $window->scheduled_ends_at->getTimestamp());
        $payload = implode(':', [$window->id, $window->credential_version, $bucket, $expires]);

        return ['credential' => base64_encode($payload).'.'.$this->signature($payload),
            'expires_at' => CarbonImmutable::createFromTimestampUTC($expires)->toIso8601String(),
            'rotation_seconds' => 30];
    }

    /** Lookup hint only; valid() must authenticate it before any attendance write. */
    public function windowHint(string $credential): ?int
    {
        if (strlen($credential) > 512) {
            return null;
        }
        $parts = explode('.', $credential);
        if (count($parts) !== 2) {
            return null;
        }
        $payload = base64_decode($parts[0], true);
        if ($payload === false || ! preg_match('/^([1-9][0-9]{0,17}):[0-9]+:[0-9]+:[0-9]+$/D', $payload, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    public function valid(AttendanceWindow $window, string $credential, CarbonImmutable $now): bool
    {
        return $this->condition($window, $credential, $now) === 'valid';
    }

    /** Only authenticated tokens may distinguish expiry; callers must separately enforce student scope. */
    public function condition(AttendanceWindow $window, string $credential, CarbonImmutable $now): string
    {
        $parts = explode('.', $credential);
        if (count($parts) !== 2 || strlen($credential) > 512) {
            return 'invalid';
        }
        $payload = base64_decode($parts[0], true);
        if ($payload === false || ! hash_equals($this->signature($payload), $parts[1])) {
            return 'invalid';
        }
        $fields = explode(':', $payload);
        if (count($fields) !== 4 || count(array_filter($fields, 'ctype_digit')) !== 4) {
            return 'invalid';
        }
        [$id, $version, $bucket, $expires] = array_map('intval', $fields);

        if ($id !== (int) $window->id || $version > $window->credential_version || $bucket > intdiv($now->getTimestamp(), 30)) {
            return 'invalid';
        }

        return $version !== $window->credential_version || $bucket !== intdiv($now->getTimestamp(), 30) || $now->getTimestamp() >= $expires ? 'expired' : 'valid';
    }
}
