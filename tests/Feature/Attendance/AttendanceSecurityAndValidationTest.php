<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - QR JWT, phone-only guard, silent validation flags, privacy & tutor cancellation tests. */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\Venue;
use App\Services\ApiJwt;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\Strategies\QrCheckInStrategy;
use Carbon\CarbonImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;

class AttendanceSecurityAndValidationTest extends AttendanceTestCase
{
    private const ANDROID_PHONE_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';

    /** @var list<string> */
    private const STUDENT_RESTRICTED_KEYS = [
        'is_flagged',
        'flag_reasons',
        'flag_details',
        'check_in_ip',
        'check_in_location',
        'distance_from_class_meters',
        'class_latitude',
        'class_longitude',
        'class_location',
    ];

    protected function addEnrolledStudent(string $studentNumber): User
    {
        $user = $this->user('student');
        $studentId = $this->row('students', [
            'user_id' => $user->id,
            'cohort_id' => $this->student->student->cohort_id,
            'student_number' => $studentNumber,
        ]);
        $this->row('student_group', [
            'student_id' => $studentId,
            'academic_group_id' => $this->groupId,
            'academic_term_id' => $this->termId,
        ]);

        return $user->fresh('student');
    }

    protected function makeFacultyAdmin(): User
    {
        $admin = $this->user('admin');
        $this->row('admins', [
            'user_id' => $admin->id,
            'faculty_id' => $this->facultyId,
            'staff_number' => uniqid('M2A'),
        ]);

        return $admin->fresh('admin');
    }

    protected function credentialsFor(ClassSession $session): array
    {
        return $this->actingAs($this->tutor)
            ->getJson('/api/attendance/sessions/'.$session->id.'/credentials')
            ->assertOk()
            ->json('data');
    }

    protected function createSecondSession(): ClassSession
    {
        return ClassSession::create([
            'timetable_slot_id' => $this->session->timetable_slot_id,
            'session_date' => '2026-12-06',
            'starts_at' => '2026-12-06 10:00:00',
            'ends_at' => '2026-12-06 12:00:00',
            'status' => 'scheduled',
        ]);
    }

    protected function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    protected function base64UrlDecode(string $segment): string
    {
        $remainder = strlen($segment) % 4;
        $padded = $remainder === 0 ? $segment : $segment.str_repeat('=', 4 - $remainder);

        return (string) base64_decode(strtr($padded, '-_', '+/'), true);
    }

    /**
     * @param  list<string>  $forbidden
     */
    protected function assertNoRestrictedKeysRecursive(mixed $node, array $forbidden, string $path = 'root'): void
    {
        if (! is_array($node)) {
            return;
        }

        foreach ($node as $key => $value) {
            $keyPath = $path.'.'.(string) $key;
            if (is_string($key)) {
                $this->assertNotContains($key, $forbidden, "Restricted key [{$key}] leaked at [{$keyPath}].");
            }
            $this->assertNoRestrictedKeysRecursive($value, $forbidden, $keyPath);
        }
    }

    public function test_qr_jwt_wraps_attendance_code_with_30s_expiry_and_separate_signature(): void
    {
        $window = $this->open();
        $data = $this->credentialsFor($this->session);

        $this->assertSame('qr_jwt_only', $data['self_service_mode']);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $data['attendance_code']);
        $this->assertSame($data['pin'], $data['attendance_code']);
        $this->assertSame('JWT', $data['qr']['token_type']);
        $this->assertSame('HS256', $data['qr']['algorithm']);
        $this->assertSame(30, $data['qr']['ttl_seconds']);
        $this->assertSame(30, $data['qr']['rotation_seconds']);

        $token = $data['qr']['token'];
        $this->assertIsString($token);
        $this->assertSame($token, $data['qr']['credential']);

        $parts = explode('.', $token);
        $this->assertCount(3, $parts);
        $header = json_decode($this->base64UrlDecode($parts[0]), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame('HS256', $header['alg'] ?? null);
        $this->assertSame('JWT', $header['typ'] ?? null);

        $nowTs = CarbonImmutable::now('UTC')->getTimestamp();
        $qrKey = (string) hex2bin((string) config('attendance.qr_jwt_secret'));
        $apiKey = (string) hex2bin((string) config('services.api_jwt_secret'));

        $previousTimestamp = JWT::$timestamp;
        $previousLeeway = JWT::$leeway;
        JWT::$timestamp = $nowTs;
        JWT::$leeway = 0;

        try {
            $claims = (array) JWT::decode($token, new Key($qrKey, 'HS256'));

            $this->assertSame((string) config('app.url'), $claims['iss']);
            $this->assertSame(QrCheckInStrategy::AUDIENCE, $claims['aud']);
            $this->assertSame(QrCheckInStrategy::PURPOSE, $claims['purpose']);
            $this->assertSame((int) $window->id, $claims['wid']);
            $this->assertSame((int) $this->session->id, $claims['sid']);
            $this->assertSame($data['attendance_code'], $claims['code']);
            $this->assertSame((int) $window->pin_version, $claims['pver']);
            $this->assertSame((int) $window->credential_version, $claims['cver']);
            $this->assertSame($nowTs, $claims['iat']);
            $this->assertSame($nowTs, $claims['nbf']);
            $this->assertSame(30, $claims['exp'] - $claims['iat']);
            $this->assertIsString($claims['jti']);
            $this->assertNotSame('', $claims['jti']);

            $apiDecodeFailed = false;
            try {
                JWT::decode($token, new Key($apiKey, 'HS256'));
            } catch (SignatureInvalidException) {
                $apiDecodeFailed = true;
            }
            $this->assertTrue($apiDecodeFailed, 'Attendance QR JWT must not verify with API_JWT_SECRET.');
        } finally {
            JWT::$timestamp = $previousTimestamp;
            JWT::$leeway = $previousLeeway;
        }

        // Domain separation: reusing API_JWT_SECRET or APP_KEY must fail closed with 503.
        config(['attendance.qr_jwt_secret' => config('services.api_jwt_secret')]);
        $this->actingAs($this->tutor)
            ->getJson('/api/attendance/sessions/'.$this->session->id.'/credentials')
            ->assertStatus(503)
            ->assertJsonPath('data.code', 'SERVICE_UNAVAILABLE');
        $this->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', ['method' => 'qr', 'credential' => $token], $this->mobileHeaders())
            ->assertStatus(503)
            ->assertJsonPath('data.code', 'SERVICE_UNAVAILABLE');

        config(['attendance.qr_jwt_secret' => config('app.key')]);
        $this->actingAs($this->tutor)
            ->getJson('/api/attendance/sessions/'.$this->session->id.'/credentials')
            ->assertStatus(503)
            ->assertJsonPath('data.code', 'SERVICE_UNAVAILABLE');
    }

    public function test_invalid_tampered_wrong_secret_and_expired_jwt_are_rejected_on_both_endpoints(): void
    {
        $this->open();
        $initial = $this->credentialsFor($this->session);
        $validJwt = $initial['qr']['credential'];
        $parts = explode('.', $validJwt);
        $payload = json_decode($this->base64UrlDecode($parts[1]), true, 16, JSON_THROW_ON_ERROR);

        $forgedWrongSecret = JWT::encode($payload, random_bytes(32), 'HS256', null, ['typ' => 'JWT']);
        $authJwt = app(ApiJwt::class)->issue($this->student);
        $algNoneEmptySig = $this->base64UrlEncode(json_encode(['alg' => 'none', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)).'.'.$parts[1].'.';
        $algNoneDummySig = $this->base64UrlEncode(json_encode(['alg' => 'none', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)).'.'.$parts[1].'.forgedsig';

        $tamperedPayload = $payload;
        $tamperedPayload['code'] = $payload['code'] === '000000' ? '999999' : '000000';
        $tamperedJwt = $parts[0].'.'.$this->base64UrlEncode(json_encode($tamperedPayload, JSON_THROW_ON_ERROR)).'.'.$parts[2];

        $endpoints = [
            '/api/attendance/check-ins',
            '/api/attendance/sessions/'.$this->session->id.'/check-ins',
        ];

        foreach ([$forgedWrongSecret, $authJwt, $algNoneEmptySig, $algNoneDummySig, $tamperedJwt] as $badToken) {
            foreach ($endpoints as $endpoint) {
                $this->actingAs($this->student)
                    ->postJson($endpoint, ['method' => 'qr', 'credential' => $badToken], $this->mobileHeaders())
                    ->assertStatus(422)
                    ->assertJsonPath('data.code', 'INVALID_QR');
            }
        }

        // Regenerating credentials immediately invalidates the previously signed JWT.
        $fresh = $this->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/pin/regenerate')
            ->assertOk()
            ->json('data');

        foreach ($endpoints as $endpoint) {
            $this->actingAs($this->student)
                ->postJson($endpoint, ['method' => 'qr', 'credential' => $validJwt], $this->mobileHeaders())
                ->assertStatus(422)
                ->assertJsonPath('data.code', 'EXPIRED_CREDENTIAL');
        }

        // Advancing exactly 30 seconds expires the fresh QR JWT on both endpoints.
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(30));
        foreach ($endpoints as $endpoint) {
            $this->actingAs($this->student)
                ->postJson($endpoint, ['method' => 'qr', 'credential' => $fresh['qr']['credential']], $this->mobileHeaders())
                ->assertStatus(422)
                ->assertJsonPath('data.code', 'EXPIRED_CREDENTIAL');
        }

        $this->assertSame(0, AttendanceRecord::whereNotNull('outcome')->count());
    }

    public function test_attendance_code_only_without_jwt_qr_is_rejected_on_both_endpoints(): void
    {
        $this->open();
        $code = $this->credentialsFor($this->session)['attendance_code'];

        $endpoints = [
            '/api/attendance/check-ins',
            '/api/attendance/sessions/'.$this->session->id.'/check-ins',
        ];

        foreach ($endpoints as $endpoint) {
            $this->actingAs($this->student)
                ->postJson($endpoint, ['method' => 'pin', 'credential' => $code], $this->mobileHeaders())
                ->assertStatus(422)
                ->assertJsonPath('data.code', 'QR_JWT_REQUIRED');

            $this->actingAs($this->student)
                ->postJson($endpoint, ['method' => 'qr', 'credential' => $code], $this->mobileHeaders())
                ->assertStatus(422)
                ->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        }

        $this->assertSame(0, AttendanceRecord::whereNotNull('outcome')->count());
    }

    public function test_only_mobile_phone_can_check_in_laptops_tablets_and_cli_are_blocked(): void
    {
        $androidStudent = $this->addEnrolledStudent('M2ANDROID');
        $this->open();
        $qr = $this->credentialsFor($this->session)['qr']['credential'];

        $endpoints = [
            '/api/attendance/check-ins',
            '/api/attendance/sessions/'.$this->session->id.'/check-ins',
        ];

        $blockedHeaderSets = [
            'macos_laptop' => ['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36'],
            'windows_laptop' => ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36'],
            'linux_desktop' => ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36'],
            'ipad_tablet' => ['User-Agent' => 'Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'],
            'android_tablet' => ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel C) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36'],
            'ch_mobile_zero' => ['User-Agent' => self::MOBILE_PHONE_UA, 'Sec-CH-UA-Mobile' => '?0'],
            'ch_desktop_platform' => ['User-Agent' => self::MOBILE_PHONE_UA, 'Sec-CH-UA-Mobile' => '?1', 'Sec-CH-UA-Platform' => '"macOS"'],
            'missing_ua' => ['User-Agent' => ''],
            'curl_cli' => ['User-Agent' => 'curl/8.0'],
            'symfony_client' => ['User-Agent' => 'Symfony'],
        ];

        foreach ($blockedHeaderSets as $headers) {
            foreach ($endpoints as $endpoint) {
                $this->actingAs($this->student)
                    ->postJson($endpoint, ['method' => 'qr', 'credential' => $qr], $headers)
                    ->assertStatus(403)
                    ->assertJsonPath('data.code', 'MOBILE_DEVICE_REQUIRED');
            }
        }

        $this->assertSame(0, AttendanceRecord::whereNotNull('outcome')->count());

        // iPhone succeeds on central endpoint.
        $this->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', ['method' => 'qr', 'credential' => $qr], $this->mobileHeaders())
            ->assertCreated()
            ->assertJsonPath('data.record.outcome', 'present');

        // Android mobile phone succeeds on session-scoped endpoint.
        $androidHeaders = [
            'User-Agent' => self::ANDROID_PHONE_UA,
            'Sec-CH-UA-Mobile' => '?1',
            'Sec-CH-UA-Platform' => '"Android"',
        ];
        $this->actingAs($androidStudent)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/check-ins', ['method' => 'qr', 'credential' => $qr], $androidHeaders)
            ->assertCreated()
            ->assertJsonPath('data.outcome', 'present');
    }

    public function test_duplicate_ip_using_laravel_request_ip_flags_both_students_retroactively_and_clears_on_cancel(): void
    {
        $studentTwo = $this->addEnrolledStudent('M2IP2');
        $studentThree = $this->addEnrolledStudent('M2IP3');
        $window = $this->open();
        $qr = $this->credentialsFor($this->session)['qr']['credential'];

        // Student 1 checks in from REMOTE_ADDR 203.0.113.10; spoofed CF-Connecting-IP must be ignored.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', ['method' => 'qr', 'credential' => $qr], $this->mobileHeaders([
                'CF-Connecting-IP' => '198.51.100.99',
                'X-Forwarded-For' => '198.51.100.88',
            ]))
            ->assertCreated();

        $record1 = AttendanceRecord::where('attendance_window_id', $window->id)
            ->where('student_id', $this->student->student->id)
            ->firstOrFail();
        $this->assertSame('203.0.113.10', $record1->check_in_ip);
        $this->assertFalse($record1->is_flagged);
        $this->assertNull($record1->flag_reasons);
        $record1Version = $record1->version;

        // Student 2 checks in from the same REMOTE_ADDR (with a different spoofed CF-Connecting-IP): flags BOTH retroactively without bumping Student 1's version.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->actingAs($studentTwo)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/check-ins', ['method' => 'qr', 'credential' => $qr], $this->mobileHeaders([
                'CF-Connecting-IP' => '198.51.100.77',
            ]))
            ->assertCreated();

        $record1->refresh();
        $record2 = AttendanceRecord::where('attendance_window_id', $window->id)
            ->where('student_id', $studentTwo->student->id)
            ->firstOrFail();

        $this->assertTrue($record1->is_flagged);
        $this->assertSame(['duplicate_ip'], $record1->flag_reasons);
        $this->assertSame('203.0.113.10', $record1->flag_details['duplicate_ip']['ip']);
        $this->assertSame(2, $record1->flag_details['duplicate_ip']['shared_count']);
        $this->assertSame([(int) $studentTwo->student->id], $record1->flag_details['duplicate_ip']['peer_student_ids']);
        $this->assertSame($record1Version, $record1->version);

        $this->assertTrue($record2->is_flagged);
        $this->assertSame(['duplicate_ip'], $record2->flag_reasons);
        $this->assertSame([(int) $this->student->student->id], $record2->flag_details['duplicate_ip']['peer_student_ids']);

        // Manual tutor marks from the same IP are never flagged as duplicate_ip.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/manual-records', [
                'student_id' => $studentThree->student->id,
                'outcome' => 'present',
                'reason' => 'Student was confirmed physically seated in class.',
            ])
            ->assertCreated();

        $record3 = AttendanceRecord::where('attendance_window_id', $window->id)
            ->where('student_id', $studentThree->student->id)
            ->firstOrFail();
        $this->assertFalse($record3->is_flagged);
        $this->assertNull($record3->check_in_ip);

        // A different window using the same IP is NOT flagged.
        $otherSession = $this->createSecondSession();
        $otherWindow = app(AttendanceService::class)->open($this->tutor, $otherSession);
        $otherQr = $this->credentialsFor($otherSession)['qr']['credential'];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', ['method' => 'qr', 'credential' => $otherQr], $this->mobileHeaders())
            ->assertCreated();

        $otherRecord = AttendanceRecord::where('attendance_window_id', $otherWindow->id)
            ->where('student_id', $this->student->student->id)
            ->firstOrFail();
        $this->assertFalse($otherRecord->is_flagged);
        $this->assertNull($otherRecord->flag_reasons);

        // Cancelling Student 2 clears Student 1's duplicate_ip flag without bumping Student 1's version.
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/records/'.$record2->id.'/cancel', [
                'reason' => 'Cancelled suspected proxy check-in on shared IP.',
                'version' => $record2->version,
            ])
            ->assertOk();

        $record1->refresh();
        $record2->refresh();
        $this->assertNull($record2->outcome);
        $this->assertFalse($record2->is_flagged);
        $this->assertNull($record2->check_in_ip);
        $this->assertFalse($record1->is_flagged);
        $this->assertNull($record1->flag_reasons);
        $this->assertNull($record1->flag_details);
        $this->assertSame($record1Version, $record1->version);
    }

    public function test_geofence_over_50m_and_missing_location_flag_silently(): void
    {
        $studentNear = $this->addEnrolledStudent('M2GEO1');
        $studentFar = $this->addEnrolledStudent('M2GEO2');
        $studentMissing = $this->addEnrolledStudent('M2GEO3');
        $admin = $this->makeFacultyAdmin();
        $adminToken = app(ApiJwt::class)->issue($admin);

        // Configure venue coordinates via PUT /api/venue (requires bearer token under AuthenticateApiUser).
        $this->putJson('/api/venue', [
            'code' => 'M2V',
            'venue_type' => 'hall',
            'capacity' => 100,
            'access_type' => 'all',
            'latitude' => 3.2162,
            'longitude' => 101.7266,
            'geofence_radius_meters' => 50,
        ], ['Authorization' => 'Bearer '.$adminToken])->assertOk();

        $venue = Venue::where('code', 'M2V')->firstOrFail();
        $this->assertEquals(3.2162, $venue->latitude);
        $this->assertEquals(101.7266, $venue->longitude);
        $this->assertSame(50, $venue->geofence_radius_meters);

        $window = $this->open();
        $qr = $this->credentialsFor($this->session)['qr']['credential'];

        // 0m (exact class coordinates) -> unflagged.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qr,
                'latitude' => 3.2162,
                'longitude' => 101.7266,
                'location_accuracy_meters' => 5.0,
            ], $this->mobileHeaders())
            ->assertCreated();

        $zeroRecord = AttendanceRecord::where('attendance_window_id', $window->id)
            ->where('student_id', $this->student->student->id)->firstOrFail();
        $this->assertFalse($zeroRecord->is_flagged);
        $this->assertEquals(0.0, $zeroRecord->distance_from_class_meters);

        // ~30m (within 50m radius) -> unflagged.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->actingAs($studentNear)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qr,
                'latitude' => 3.21647,
                'longitude' => 101.7266,
            ], $this->mobileHeaders())
            ->assertCreated();

        $nearRecord = AttendanceRecord::where('attendance_window_id', $window->id)
            ->where('student_id', $studentNear->student->id)->firstOrFail();
        $this->assertFalse($nearRecord->is_flagged);
        $this->assertGreaterThan(25.0, $nearRecord->distance_from_class_meters);
        $this->assertLessThanOrEqual(50.0, $nearRecord->distance_from_class_meters);

        // ~120m (> 50m radius) -> silently succeeds (201) and is flagged outside_geofence.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.3'])
            ->actingAs($studentFar)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qr,
                'latitude' => 3.21728,
                'longitude' => 101.7266,
            ], $this->mobileHeaders())
            ->assertCreated();

        $farRecord = AttendanceRecord::where('attendance_window_id', $window->id)
            ->where('student_id', $studentFar->student->id)->firstOrFail();
        $this->assertTrue($farRecord->is_flagged);
        $this->assertSame(['outside_geofence'], $farRecord->flag_reasons);
        $this->assertGreaterThan(50.0, $farRecord->distance_from_class_meters);

        // Missing latitude/longitude -> silently succeeds (201) and is flagged location_missing.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
            ->actingAs($studentMissing)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qr,
            ], $this->mobileHeaders())
            ->assertCreated();

        $missingRecord = AttendanceRecord::where('attendance_window_id', $window->id)
            ->where('student_id', $studentMissing->student->id)->firstOrFail();
        $this->assertTrue($missingRecord->is_flagged);
        $this->assertSame(['location_missing'], $missingRecord->flag_reasons);
        $this->assertNull($missingRecord->distance_from_class_meters);

        // Optional location override on POST /sessions/{id}/open supersedes venue coordinates & radius.
        $overrideSession = $this->createSecondSession();
        $overrideWindowResp = $this->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$overrideSession->id.'/open', [
                'latitude' => 3.1000,
                'longitude' => 101.6000,
                'geofence_radius_meters' => 80,
            ])
            ->assertCreated();
        $this->assertEquals(3.1, $overrideWindowResp->json('data.class_latitude'));
        $this->assertEquals(101.6, $overrideWindowResp->json('data.class_longitude'));
        $this->assertSame(80, $overrideWindowResp->json('data.geofence_radius_meters'));

        $overrideWindowId = (int) $overrideWindowResp->json('data.id');
        $overrideQr = $this->credentialsFor($overrideSession)['qr']['credential'];

        // ~61m is inside overridden 80m radius -> unflagged.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/sessions/'.$overrideSession->id.'/check-ins', [
                'method' => 'qr',
                'credential' => $overrideQr,
                'latitude' => 3.10055,
                'longitude' => 101.6000,
            ], $this->mobileHeaders())
            ->assertCreated();

        $overrideInRecord = AttendanceRecord::where('attendance_window_id', $overrideWindowId)
            ->where('student_id', $this->student->student->id)->firstOrFail();
        $this->assertFalse($overrideInRecord->is_flagged);
        $this->assertGreaterThan(50.0, $overrideInRecord->distance_from_class_meters);
        $this->assertLessThanOrEqual(80.0, $overrideInRecord->distance_from_class_meters);

        // ~100m is outside overridden 80m radius -> flagged outside_geofence.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.6'])
            ->actingAs($studentNear)
            ->postJson('/api/attendance/sessions/'.$overrideSession->id.'/check-ins', [
                'method' => 'qr',
                'credential' => $overrideQr,
                'latitude' => 3.1009,
                'longitude' => 101.6000,
            ], $this->mobileHeaders())
            ->assertCreated();

        $overrideOutRecord = AttendanceRecord::where('attendance_window_id', $overrideWindowId)
            ->where('student_id', $studentNear->student->id)->firstOrFail();
        $this->assertTrue($overrideOutRecord->is_flagged);
        $this->assertSame(['outside_geofence'], $overrideOutRecord->flag_reasons);
        $this->assertEquals(80, $overrideOutRecord->flag_details['outside_geofence']['allowed_radius_meters']);
    }

    public function test_students_never_see_flags_or_telemetry_while_tutors_and_admins_can(): void
    {
        $peer = $this->addEnrolledStudent('M2PEER');
        $cleanStudent = $this->addEnrolledStudent('M2CLEAN');
        $admin = $this->makeFacultyAdmin();

        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/open', [
                'latitude' => 3.2162,
                'longitude' => 101.7266,
                'geofence_radius_meters' => 50,
            ])
            ->assertCreated();
        $qrOne = $this->credentialsFor($this->session)['qr']['credential'];

        $sessionTwo = $this->createSecondSession();
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$sessionTwo->id.'/open', [
                'latitude' => 3.2162,
                'longitude' => 101.7266,
                'geofence_radius_meters' => 50,
            ])
            ->assertCreated();
        $qrTwo = $this->credentialsFor($sessionTwo)['qr']['credential'];

        // Clean student inside geofence on distinct IP -> unflagged.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
            ->actingAs($cleanStudent)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qrOne,
                'latitude' => 3.2162,
                'longitude' => 101.7266,
            ], $this->mobileHeaders())
            ->assertCreated();

        // Peer checks in on shared IP 203.0.113.55.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->actingAs($peer)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qrOne,
                'latitude' => 3.2162,
                'longitude' => 101.7266,
            ], $this->mobileHeaders())
            ->assertCreated();

        // Target student checks in via central endpoint with duplicate IP AND outside geofence.
        $centralResp = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qrOne,
                'latitude' => 3.21728,
                'longitude' => 101.7266,
                'location_accuracy_meters' => 12.0,
            ], $this->mobileHeaders())
            ->assertCreated();
        $this->assertNoRestrictedKeysRecursive($centralResp->json(), self::STUDENT_RESTRICTED_KEYS, 'POST /check-ins');

        // Target student checks in on sessionTwo via session-scoped endpoint omitting location (location_missing).
        $sessionCheckInResp = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.66'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/sessions/'.$sessionTwo->id.'/check-ins', [
                'method' => 'qr',
                'credential' => $qrTwo,
            ], $this->mobileHeaders())
            ->assertCreated();
        $this->assertNoRestrictedKeysRecursive($sessionCheckInResp->json(), self::STUDENT_RESTRICTED_KEYS, 'POST /sessions/{id}/check-ins');

        $recordId = (int) $centralResp->json('data.record.id');

        $studentGetEndpoints = [
            '/api/attendance/sessions',
            '/api/attendance/sessions/'.$this->session->id,
            '/api/attendance/my-records',
            '/api/attendance/my-overview',
            '/api/attendance/records',
            '/api/attendance/records/'.$recordId,
            '/api/attendance/records/'.$recordId.'/changes',
            '/api/attendance/analytics-summary',
        ];

        foreach ($studentGetEndpoints as $endpoint) {
            $resp = $this->actingAs($this->student)->getJson($endpoint)->assertOk();
            $this->assertNoRestrictedKeysRecursive($resp->json(), self::STUDENT_RESTRICTED_KEYS, 'GET '.$endpoint);
        }

        // Student probing ?flagged=1 must receive 403 on all student record/overview endpoints.
        $this->actingAs($this->student)->getJson('/api/attendance/my-records?flagged=1')->assertForbidden();
        $this->actingAs($this->student)->getJson('/api/attendance/records?flagged=1')->assertForbidden();
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview?flagged=1')->assertForbidden();

        // Both tutor and faculty admin see all flag fields, attendance_counts.flagged, class_location, and ?flagged filters.
        foreach ([$this->tutor, $admin] as $staff) {
            $sessionResp = $this->actingAs($staff)
                ->getJson('/api/attendance/sessions/'.$this->session->id)
                ->assertOk()
                ->assertJsonPath('data.attendance_counts.flagged', 2)
                ->assertJsonPath('data.class_location.configured', true)
                ->assertJsonPath('data.class_location.radius_meters', 50);
            $this->assertEquals(3.2162, $sessionResp->json('data.class_location.latitude'));
            $this->assertEquals(101.7266, $sessionResp->json('data.class_location.longitude'));
            $this->assertEquals(3.2162, $sessionResp->json('data.window.class_latitude'));
            $this->assertEquals(101.7266, $sessionResp->json('data.window.class_longitude'));

            $recordResp = $this->actingAs($staff)
                ->getJson('/api/attendance/records/'.$recordId)
                ->assertOk()
                ->assertJsonPath('data.is_flagged', true)
                ->assertJsonPath('data.flag_reasons', ['duplicate_ip', 'outside_geofence'])
                ->assertJsonPath('data.check_in_ip', '203.0.113.55');
            $this->assertArrayHasKey('duplicate_ip', $recordResp->json('data.flag_details'));
            $this->assertArrayHasKey('outside_geofence', $recordResp->json('data.flag_details'));
            $this->assertEquals(3.21728, $recordResp->json('data.check_in_location.latitude'));
            $this->assertEquals(101.7266, $recordResp->json('data.check_in_location.longitude'));
            $this->assertGreaterThan(50, $recordResp->json('data.distance_from_class_meters'));

            $flaggedRoster = $this->actingAs($staff)
                ->getJson('/api/attendance/sessions/'.$this->session->id.'/roster?flagged=1')
                ->assertOk()
                ->assertJsonCount(2, 'data.records')
                ->json('data.records');
            foreach ($flaggedRoster as $row) {
                $this->assertTrue($row['is_flagged']);
            }

            $unflaggedRoster = $this->actingAs($staff)
                ->getJson('/api/attendance/sessions/'.$this->session->id.'/roster?flagged=0')
                ->assertOk()
                ->assertJsonCount(1, 'data.records')
                ->json('data.records');
            $this->assertFalse($unflaggedRoster[0]['is_flagged']);

            $flaggedRecords = $this->actingAs($staff)
                ->getJson('/api/attendance/records?flagged=1')
                ->assertOk()
                ->assertJsonCount(3, 'data.records')
                ->json('data.records');
            foreach ($flaggedRecords as $row) {
                $this->assertTrue($row['is_flagged']);
            }

            $unflaggedRecords = $this->actingAs($staff)
                ->getJson('/api/attendance/records?flagged=0')
                ->assertOk()
                ->json('data.records');
            $this->assertNotEmpty($unflaggedRecords);
            foreach ($unflaggedRecords as $row) {
                $this->assertFalse($row['is_flagged']);
            }
        }
    }

    public function test_tutor_can_manually_mark_and_cancel_student_attendance(): void
    {
        $studentTwo = $this->addEnrolledStudent('M2CAN2');
        $admin = $this->makeFacultyAdmin();

        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/open', [
                'latitude' => 3.2162,
                'longitude' => 101.7266,
                'geofence_radius_meters' => 50,
            ])
            ->assertCreated();
        $qr = $this->credentialsFor($this->session)['qr']['credential'];

        // Tutor manually marks studentTwo present.
        $manualResp = $this->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/manual-records', [
                'student_id' => $studentTwo->student->id,
                'outcome' => 'present',
                'reason' => 'Student checked in manually due to flat phone battery.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.outcome', 'present')
            ->assertJsonPath('data.recording_method', 'manual')
            ->assertJsonPath('data.is_flagged', false);
        $record2 = AttendanceRecord::findOrFail((int) $manualResp->json('data.id'));

        // Student 1 checks in outside geofence so telemetry & flag fields are populated.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qr,
                'latitude' => 3.21728,
                'longitude' => 101.7266,
            ], $this->mobileHeaders())
            ->assertCreated();

        $record1 = AttendanceRecord::where('class_session_id', $this->session->id)
            ->where('student_id', $this->student->student->id)
            ->firstOrFail();
        $this->assertTrue($record1->is_flagged);
        $versionBeforeCancel = $record1->version;

        // Students and faculty admins are forbidden from cancelling attendance.
        $cancelPayload = [
            'reason' => 'Student was confirmed not physically present in class.',
            'version' => $versionBeforeCancel,
        ];
        $this->actingAs($this->student)
            ->postJson('/api/attendance/records/'.$record1->id.'/cancel', $cancelPayload)
            ->assertForbidden();
        $this->actingAs($admin)
            ->postJson('/api/attendance/records/'.$record1->id.'/cancel', $cancelPayload)
            ->assertForbidden();

        // Stale optimistic-locking version returns 409.
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/records/'.$record1->id.'/cancel', [
                'reason' => 'Stale version cancellation attempt by tutor.',
                'version' => $versionBeforeCancel - 1,
            ])
            ->assertConflict();

        // Cancelling on an open window resets outcome to null, clears flags/telemetry, increments version, and writes attendance.cancelled.
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/records/'.$record1->id.'/cancel', $cancelPayload)
            ->assertOk()
            ->assertJsonPath('data.outcome', null)
            ->assertJsonPath('data.recording_method', null)
            ->assertJsonPath('data.checked_in_at', null)
            ->assertJsonPath('data.is_flagged', false)
            ->assertJsonPath('data.flag_reasons', [])
            ->assertJsonPath('data.flag_details', null)
            ->assertJsonPath('data.check_in_ip', null)
            ->assertJsonPath('data.check_in_location', null)
            ->assertJsonPath('data.distance_from_class_meters', null)
            ->assertJsonPath('data.version', $versionBeforeCancel + 1);

        $cancelledEvent = AttendanceRecordChange::where('attendance_record_id', $record1->id)
            ->where('event_type', 'attendance.cancelled')
            ->first();
        $this->assertNotNull($cancelledEvent);
        $this->assertSame('present', $cancelledEvent->before_values['outcome']);
        $this->assertNull($cancelledEvent->after_values['outcome']);
        $this->assertSame('Student was confirmed not physically present in class.', $cancelledEvent->reason);

        // Cancelling an already-unresolved record returns 409.
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/records/'.$record1->id.'/cancel', [
                'reason' => 'Duplicate cancel on already unresolved record.',
                'version' => $versionBeforeCancel + 1,
            ])
            ->assertConflict();

        // Student can re-scan after cancellation while the window remains open.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->actingAs($this->student)
            ->postJson('/api/attendance/check-ins', [
                'method' => 'qr',
                'credential' => $qr,
                'latitude' => 3.2162,
                'longitude' => 101.7266,
            ], $this->mobileHeaders())
            ->assertCreated()
            ->assertJsonPath('data.record.outcome', 'present');

        $record1->refresh();
        $this->assertSame('present', $record1->outcome?->value);
        $this->assertFalse($record1->is_flagged);

        // Cancelling with mark_absent: true on an open window sets outcome to absent with recording_method manual.
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/records/'.$record2->id.'/cancel', [
                'reason' => 'Student left immediately after roll call without permission.',
                'version' => $record2->version,
                'mark_absent' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.outcome', 'absent')
            ->assertJsonPath('data.recording_method', 'manual')
            ->assertJsonPath('data.checked_in_at', null);

        // Cancelling on a finalized window automatically sets outcome to absent even without mark_absent.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 04:00:00', 'UTC'));
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/sessions/'.$this->session->id.'/close', [
                'reason' => 'Finalizing completed class attendance window.',
            ])
            ->assertOk();

        $record1->refresh();
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/records/'.$record1->id.'/cancel', [
                'reason' => 'Post-finalization review invalidated check-in.',
                'version' => $record1->version,
            ])
            ->assertOk()
            ->assertJsonPath('data.outcome', 'absent')
            ->assertJsonPath('data.recording_method', 'manual')
            ->assertJsonPath('data.checked_in_at', null)
            ->assertJsonPath('data.check_in_ip', null);

        // Expired correction period rejects cancellation with 403.
        $record1->refresh();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 04:00:01', 'UTC'));
        $this->actingAs($this->tutor)
            ->postJson('/api/attendance/records/'.$record1->id.'/cancel', [
                'reason' => 'Late cancellation attempt after correction deadline.',
                'version' => $record1->version,
            ])
            ->assertForbidden();
    }
}
