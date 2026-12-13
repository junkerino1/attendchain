<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\DTOs\Attendance\CheckInContext;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;

class AttendanceValidationService
{
    public const FLAG_DUPLICATE_IP = 'duplicate_ip';

    public const FLAG_OUTSIDE_GEOFENCE = 'outside_geofence';

    public const FLAG_LOCATION_MISSING = 'location_missing';

    private const EARTH_RADIUS_METERS = 6371000.0;

    public function defaultRadiusMeters(): float
    {
        $configured = config('attendance.geofence_radius_meters', 50.0);
        $radius = is_numeric($configured) ? (float) $configured : 50.0;

        return max(1.0, $radius);
    }

    public function normalizeIp(?string $ip): ?string
    {
        if ($ip === null) {
            return null;
        }

        $trimmed = trim($ip);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = @inet_pton($trimmed);
        if ($packed === false) {
            return null;
        }

        // Map IPv4-mapped IPv6 addresses (::ffff:a.b.c.d) to canonical IPv4 so duplicate IP checks match.
        if (strlen($packed) === 16 && str_starts_with($packed, "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")) {
            $packed = substr($packed, 12, 4);
        }

        $canonical = @inet_ntop($packed);
        if ($canonical === false) {
            return null;
        }

        return substr(strtolower($canonical), 0, 45);
    }

    public function distanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $lat1Rad = deg2rad($lat1);
        $lat2Rad = deg2rad($lat2);
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLon = deg2rad($lon2 - $lon1);

        $sinLat = sin($deltaLat / 2.0);
        $sinLon = sin($deltaLon / 2.0);

        $a = ($sinLat * $sinLat) + (cos($lat1Rad) * cos($lat2Rad) * $sinLon * $sinLon);
        $a = max(0.0, min(1.0, $a));

        $c = 2.0 * atan2(sqrt($a), sqrt(1.0 - $a));

        return round(self::EARTH_RADIUS_METERS * $c, 2);
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, radius_meters: float, configured: bool}
     */
    public function resolveClassLocation(ClassSession $session, ?AttendanceWindow $window = null): array
    {
        $venue = $session->venue ?? $session->timetableSlot?->venue;

        $latitude = null;
        $longitude = null;

        if ($window !== null && $window->class_latitude !== null && $window->class_longitude !== null) {
            $latitude = (float) $window->class_latitude;
            $longitude = (float) $window->class_longitude;
        } elseif ($venue !== null && $venue->latitude !== null && $venue->longitude !== null) {
            $latitude = (float) $venue->latitude;
            $longitude = (float) $venue->longitude;
        }

        $rawRadius = $window?->geofence_radius_meters ?? $venue?->geofence_radius_meters;
        $radius = is_numeric($rawRadius) ? max(1.0, (float) $rawRadius) : $this->defaultRadiusMeters();

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'radius_meters' => $radius,
            'configured' => $latitude !== null && $longitude !== null,
        ];
    }

    /**
     * Populate telemetry and geofence flags on the record without saving; caller saves atomically inside a transaction.
     */
    public function applyCheckInTelemetry(
        AttendanceRecord $record,
        ClassSession $session,
        AttendanceWindow $window,
        CheckInContext $context,
    ): void {
        $ip = $this->normalizeIp($context->ipAddress);

        $userAgent = null;
        if ($context->userAgent !== null) {
            $trimmedUa = trim($context->userAgent);
            if ($trimmedUa !== '') {
                $userAgent = mb_substr($trimmedUa, 0, 512);
            }
        }

        $classLocation = $this->resolveClassLocation($session, $window);
        $reasons = [];
        $details = [];
        $distance = null;

        if ($classLocation['configured']) {
            if ($context->latitude !== null && $context->longitude !== null) {
                $distance = $this->distanceMeters(
                    $context->latitude,
                    $context->longitude,
                    $classLocation['latitude'],
                    $classLocation['longitude'],
                );

                if ($distance > $classLocation['radius_meters']) {
                    $reasons[] = self::FLAG_OUTSIDE_GEOFENCE;
                    $details[self::FLAG_OUTSIDE_GEOFENCE] = [
                        'distance_meters' => $distance,
                        'allowed_radius_meters' => $classLocation['radius_meters'],
                        'student_latitude' => $context->latitude,
                        'student_longitude' => $context->longitude,
                        'class_latitude' => $classLocation['latitude'],
                        'class_longitude' => $classLocation['longitude'],
                    ];
                }
            } elseif ((bool) config('attendance.flag_missing_location', true)) {
                $reasons[] = self::FLAG_LOCATION_MISSING;
                $details[self::FLAG_LOCATION_MISSING] = [
                    'allowed_radius_meters' => $classLocation['radius_meters'],
                    'class_latitude' => $classLocation['latitude'],
                    'class_longitude' => $classLocation['longitude'],
                ];
            }
        }

        $record->forceFill([
            'check_in_ip' => $ip,
            'check_in_user_agent' => $userAgent,
            'check_in_latitude' => $context->latitude,
            'check_in_longitude' => $context->longitude,
            'check_in_location_accuracy_meters' => $context->accuracyMeters,
            'distance_from_class_meters' => $distance,
            'is_flagged' => $reasons !== [],
            'flag_reasons' => $reasons !== [] ? $reasons : null,
            'flag_details' => $details !== [] ? $details : null,
        ]);
    }

    /**
     * Recompute duplicate-IP flags across a locked attendance window inside an active transaction.
     *
     * Never increments record version or modifies record outcome.
     */
    public function recomputeDuplicateIpFlags(AttendanceWindow $window): void
    {
        $records = $window->records()
            ->where(static function ($query): void {
                $query->whereNotNull('check_in_ip')
                    ->orWhere('is_flagged', true);
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        /** @var array<string, list<int>> $ipGroups */
        $ipGroups = [];
        foreach ($records as $record) {
            if ($this->isActiveSelfServiceCheckIn($record)) {
                $ipGroups[$record->check_in_ip][] = (int) $record->student_id;
            }
        }

        foreach ($records as $record) {
            $existingFlagged = (bool) $record->is_flagged;
            $existingReasons = is_array($record->flag_reasons) ? $record->flag_reasons : null;
            $existingDetails = is_array($record->flag_details) ? $record->flag_details : null;

            $reasons = array_values(array_unique(array_filter(
                $existingReasons ?? [],
                static fn (mixed $reason): bool => is_string($reason) && $reason !== self::FLAG_DUPLICATE_IP,
            )));
            $details = $existingDetails ?? [];
            unset($details[self::FLAG_DUPLICATE_IP]);

            if ($this->isActiveSelfServiceCheckIn($record) && count($ipGroups[$record->check_in_ip] ?? []) >= 2) {
                $groupStudentIds = $ipGroups[$record->check_in_ip];
                $peerStudentIds = array_values(array_map(
                    'intval',
                    array_filter($groupStudentIds, static fn (int $sid): bool => $sid !== (int) $record->student_id),
                ));
                sort($peerStudentIds);

                $reasons[] = self::FLAG_DUPLICATE_IP;
                $details[self::FLAG_DUPLICATE_IP] = [
                    'ip' => $record->check_in_ip,
                    'shared_count' => count($groupStudentIds),
                    'peer_student_ids' => $peerStudentIds,
                ];
            }

            $reasons = array_values(array_unique($reasons));
            sort($reasons);

            $newFlagged = $reasons !== [];
            $newReasons = $newFlagged ? $reasons : null;
            $newDetails = $details !== [] ? $details : null;

            if ($existingFlagged !== $newFlagged
                || $existingReasons !== $newReasons
                || ! $this->equalNullableArrays($existingDetails, $newDetails)
            ) {
                // Flag recomputation can change another student's record without an outcome change.
                // Record only flag state/reasons, never raw IP, location or peer personal details.
                $before = ['is_flagged' => $existingFlagged, 'flag_reasons' => $existingReasons];
                $record->forceFill([
                    'is_flagged' => $newFlagged,
                    'flag_reasons' => $newReasons,
                    'flag_details' => $newDetails,
                ])->save();
                app(AttendanceHistory::class)->record($window, $record, null, 'attendance.flags_updated',
                    $before, ['is_flagged' => $newFlagged, 'flag_reasons' => $newReasons],
                    'Attendance review flags recomputed.');
            }
        }
    }

    /**
     * Clear telemetry and flag columns on the record without saving.
     */
    public function clearCheckInTelemetry(AttendanceRecord $record): void
    {
        $record->forceFill([
            'check_in_ip' => null,
            'check_in_user_agent' => null,
            'check_in_latitude' => null,
            'check_in_longitude' => null,
            'check_in_location_accuracy_meters' => null,
            'distance_from_class_meters' => null,
            'is_flagged' => false,
            'flag_reasons' => null,
            'flag_details' => null,
        ]);
    }

    private function isActiveSelfServiceCheckIn(AttendanceRecord $record): bool
    {
        return $record->outcome !== null
            && $record->checked_in_at !== null
            && is_string($record->check_in_ip)
            && $record->check_in_ip !== '';
    }

    /**
     * @param  ?array<mixed>  $left
     * @param  ?array<mixed>  $right
     */
    private function equalNullableArrays(?array $left, ?array $right): bool
    {
        if ($left === null || $right === null) {
            return $left === $right;
        }

        return $this->canonicalizeForComparison($left) === $this->canonicalizeForComparison($right);
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private function canonicalizeForComparison(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalizeForComparison($item);
            }
        }

        return $value;
    }
}
