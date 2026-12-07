<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notification Management)
 * Description: Cross-module integration, security hardening, Module 6 blockchain audit anchoring,
 *              Module 7 HTTP consumption/fallback, tutor-scoped Module 3 trends, IFA headers,
 *              rate limiting, CSV formula neutralization, and Blade web portal feature tests.
 */

namespace Tests\Feature;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Mail\AttendChainAlertMail;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\ClassGroup;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Faculty;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\Log;
use App\Models\NotificationRecord;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Models\TeachingClass;
use App\Models\Timetable;
use App\Models\TimetableSlot;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Venue;
use App\Services\Integration\AttendChainApiProxy;
use Database\Seeders\AttendChainModule4And5Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\TestCase;

class Module45CrossModuleAndPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'audit_user.blockchain.driver' => 'embedded',
            'audit_user.blockchain.embedded_ledger_path' => ':memory:',
            'audit_user.ai.driver' => 'rule_based',
            'services.api_jwt_secret' => str_repeat('c', 64),
            'attendchain.mail.mailer' => 'array',
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.demo_fixtures' => false,
            'attendchain.integration.allowed_hosts' => ['127.0.0.1', 'localhost'],
            'attendchain.integration.internal_api_token' => 'test-internal-token',
            'attendchain.integration.modules.course_timetable.enabled' => false,
            'attendchain.integration.modules.attendance.enabled' => false,
            'attendchain.integration.modules.leave.enabled' => false,
            'attendchain.integration.modules.user.enabled' => false,
        ]);

        $this->seed(AttendChainModule4And5Seeder::class);

        foreach ([
            'admin' => 'admin@tarc.edu.my',
            'parent-lim' => 'parent.lim@tarc.edu.my',
            'parent-tan' => 'parent.tan@tarc.edu.my',
            'student-wei' => 'student.wei@tarc.edu.my',
            'tutor-ong' => 'tutor.ong@tarc.edu.my',
        ] as $key => $email) {
            User::query()
                ->where('email', $email)
                ->firstOrFail()
                ->forceFill(['api_token_hash' => hash('sha256', hash('sha256', 'cross-'.$key))])
                ->save();
        }
    }

    public function test_api_proxy_blocks_ssrf_urls_and_unwraps_standard_and_api_envelopes(): void
    {
        /** @var AttendChainApiProxy $proxy */
        $proxy = $this->app->make(AttendChainApiProxy::class);

        // 1. Direct assertAllowedUrl() checks for SSRF hosts, disallowed schemes, and embedded credentials
        $disallowedUrls = [
            'http://169.254.169.254/latest/meta-data',
            'https://evil.example.com/api/users/role',
            'ftp://127.0.0.1:8007/api/users/role',
            'http://user:pass@127.0.0.1:8007/api/users/role',
        ];

        foreach ($disallowedUrls as $badUrl) {
            $threw = false;
            try {
                $proxy->assertAllowedUrl($badUrl);
            } catch (RuntimeException) {
                $threw = true;
            }
            $this->assertTrue($threw, "Expected assertAllowedUrl() to reject [{$badUrl}].");
        }

        // Credential redaction helper strips userinfo safely
        $redacted = $proxy->redactUrlCredentials('http://user:supersecret@127.0.0.1:8007/api/users/role');
        $this->assertStringNotContainsString('supersecret', $redacted);
        $this->assertStringContainsString('[REDACTED]@127.0.0.1:8007', $redacted);

        // 2. get() returns null safely without issuing outbound requests for disallowed URLs
        Http::fake();

        foreach (['http://169.254.169.254', 'https://evil.example.com', 'ftp://127.0.0.1:8007', 'http://user:pass@127.0.0.1:8007'] as $badBaseUrl) {
            config()->set('attendchain.integration.modules.user.base_url', $badBaseUrl);
            $this->assertNull($proxy->get('user', 'user_role', ['user_id' => 1]));
        }

        Http::assertNothingSent();

        // 3. Reset HTTP fake factory and base URLs, then verify StandardApiResponse + ApiEnvelope unwrapping and IFA headers
        config()->set('attendchain.integration.modules.user.base_url', 'http://127.0.0.1:8007');
        config()->set('attendchain.integration.modules.leave.base_url', 'http://127.0.0.1:8003');

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            '127.0.0.1:8007/api/users/role*' => Http::response([
                'status' => '200',
                'title' => 'User Role Resolved',
                'desc' => 'Canonical role returned by Module 7.',
                'ip_addr' => '127.0.0.1',
                'timestamp' => '2026-10-15T10:00:00Z',
                'data' => [
                    'user_id' => 1,
                    'canonical_role' => 'faculty_admin',
                ],
            ], 200),
            '127.0.0.1:8003/api/leaves/analytics-trends*' => Http::response([
                'status' => '200',
                'success' => true,
                'message' => 'OK',
                'data' => [
                    'status' => 'ok',
                    'data' => [
                        'leave_summary' => ['total' => 7, 'approved' => 5],
                        'replacement_summary' => ['total' => 2, 'approved' => 2],
                    ],
                ],
                'meta' => [
                    'request_id' => 'm3-envelope-req-1',
                    'timestamp' => '2026-10-15T10:00:00Z',
                ],
            ], 200),
        ]);

        $unwrappedModule7 = $proxy->get('user', 'user_role', ['user_id' => 1]);
        $this->assertSame([
            'user_id' => 1,
            'canonical_role' => 'faculty_admin',
        ], $unwrappedModule7);

        $unwrappedModule3 = $proxy->get('leave', 'trends');
        $this->assertSame(7, $unwrappedModule3['leave_summary']['total'] ?? null);
        $this->assertSame(2, $unwrappedModule3['replacement_summary']['total'] ?? null);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $requestId = $request->header('X-Request-Id')[0] ?? '';
            $timestamp = $request->header('X-Timestamp')[0] ?? '';

            return str_contains($request->url(), '127.0.0.1:8007/api/users/role')
                && $requestId !== ''
                && $timestamp !== '';
        });

        Http::assertSent(function (HttpClientRequest $request): bool {
            $requestId = $request->header('X-Request-Id')[0] ?? '';
            $timestamp = $request->header('X-Timestamp')[0] ?? '';

            return str_contains($request->url(), '127.0.0.1:8003/api/leaves/analytics-trends')
                && $requestId !== ''
                && $timestamp !== '';
        });
    }

    public function test_composite_user_access_gateway_consumes_module7_standard_api_response_and_falls_back_on_500(): void
    {
        config()->set('attendchain.integration.modules.user.enabled', true);

        $admin = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $studentHui = Student::query()->where('student_number', '25WMR09802')->firstOrFail();
        $studentTan = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        Http::fake([
            '127.0.0.1:8007/api/users/role*' => Http::response([
                'status' => '200',
                'title' => 'Role Lookup',
                'desc' => 'Resolved canonical user role.',
                'ip_addr' => '127.0.0.1',
                'timestamp' => '2026-10-15T10:00:00Z',
                'data' => [
                    'canonical_role' => 'faculty_admin',
                ],
            ], 200),
            '127.0.0.1:8007/api/users/parent-links/verify*' => Http::response([
                'status' => '200',
                'title' => 'Parent Link Verification',
                'desc' => 'Verified active parent-student link.',
                'ip_addr' => '127.0.0.1',
                'timestamp' => '2026-10-15T10:00:00Z',
                'data' => [
                    'linked' => true,
                ],
            ], 200),
            '127.0.0.1:8007/api/users/parent-links*' => Http::response([
                'status' => '200',
                'title' => 'Parent Links',
                'desc' => 'Fetched linked student IDs.',
                'ip_addr' => '127.0.0.1',
                'timestamp' => '2026-10-15T10:00:00Z',
                'data' => [
                    'linked_student_ids' => [$studentWei->id, $studentHui->id],
                ],
            ], 200),
        ]);

        /** @var UserAccessGatewayInterface $gateway */
        $gateway = $this->app->make(UserAccessGatewayInterface::class);

        $this->assertSame('faculty_admin', $gateway->resolveRole($admin));
        $this->assertSame('module7_api', $gateway->sourceName());

        $this->assertSame([$studentWei->id, $studentHui->id], $gateway->getLinkedStudentIds($parentLim));
        $this->assertSame('module7_api', $gateway->sourceName());

        $this->assertTrue($gateway->isParentLinkedToStudent($parentLim, $studentWei->id));
        $this->assertSame('module7_api', $gateway->sourceName());

        // Now simulate Module 7 HTTP 500 failure and verify clean local fallback to users_table / parent_student
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            '127.0.0.1:8007/api/users/*' => Http::response(['message' => 'Module 7 unavailable'], 500),
        ]);

        /** @var UserAccessGatewayInterface $fallbackGateway */
        $fallbackGateway = $this->app->make(UserAccessGatewayInterface::class);

        $this->assertSame('faculty_admin', $fallbackGateway->resolveRole($admin));
        $this->assertSame('users_table', $fallbackGateway->sourceName());

        $linkedIds = $fallbackGateway->getLinkedStudentIds($parentLim);
        $this->assertEqualsCanonicalizing([$studentWei->id, $studentHui->id], $linkedIds);
        $this->assertSame('parent_student', $fallbackGateway->sourceName());

        $this->assertTrue($fallbackGateway->isParentLinkedToStudent($parentLim, $studentWei->id));
        $this->assertSame('parent_student', $fallbackGateway->sourceName());

        $this->assertFalse($fallbackGateway->isParentLinkedToStudent($parentLim, $studentTan->id));
        $this->assertSame('parent_student', $fallbackGateway->sourceName());
    }

    public function test_parent_portal_returns_module7_link_metadata_without_exposing_code_hash(): void
    {
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();

        $linkedTimestamp = now()->subDays(3)->startOfSecond();
        DB::table('parent_student')
            ->where('parent_user_id', $parentLim->id)
            ->where('student_id', $studentWei->id)
            ->update(['created_at' => $linkedTimestamp, 'updated_at' => $linkedTimestamp]);

        $secretCodeHash = hash('sha256', 'ATTENDCHAIN-INVITE-RAW-CODE-9999');

        ParentLinkInvitation::query()->create([
            'student_id' => $studentWei->id,
            'created_by_user_id' => $studentWei->user_id,
            'parent_email' => $parentLim->email,
            'code_hash' => $secretCodeHash,
            'code_prefix' => 'AC-9021',
            'status' => ParentLinkInvitation::STATUS_ACCEPTED,
            'expires_at' => now()->addDays(7),
            'accepted_by_parent_user_id' => $parentLim->id,
            'accepted_at' => now()->subDay(),
        ]);

        // 1. GET /api/parent/students includes link_status and linked_at
        $studentsResponse = $this->withToken(hash('sha256', 'cross-parent-lim'))
            ->getJson('/api/parent/students')
            ->assertStatus(200);

        $students = collect($studentsResponse->json('data.data'));
        $this->assertCount(2, $students);

        foreach ($students as $item) {
            $this->assertSame('active', $item['link_status'] ?? null);
            $this->assertArrayHasKey('linked_at', $item);
            if ($item['linked_at'] !== null) {
                $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', (string) $item['linked_at']);
            }
        }

        $weiRow = $students->firstWhere('student_number', '25WMR09801');
        $this->assertNotNull($weiRow);
        $this->assertSame($linkedTimestamp->toIso8601String(), $weiRow['linked_at']);

        // 2. GET /api/parent/students/{student}/overview includes link_governance & never exposes code_hash
        $overviewResponse = $this->withToken(hash('sha256', 'cross-parent-lim'))
            ->getJson("/api/parent/students/{$studentWei->id}/overview")
            ->assertStatus(200)
            ->assertJsonPath('data.data.link_governance.is_linked', true)
            ->assertJsonPath('data.data.link_governance.link_source', 'parent_student')
            ->assertJsonPath('data.data.link_governance.accepted_invitation.code_prefix', 'AC-9021')
            ->assertJsonPath('data.data.link_governance.accepted_invitation.status', ParentLinkInvitation::STATUS_ACCEPTED)
            ->assertJsonPath('data.data.link_governance.endpoints.list_links', '/api/users/parent-links')
            ->assertJsonPath('data.data.link_governance.endpoints.accept_invitation', '/api/users/parent-links/accept')
            ->assertJsonPath('data.data.link_governance.endpoints.revoke_link', "/api/users/parent-links/{$studentWei->id}");

        $acceptedInvitation = $overviewResponse->json('data.data.link_governance.accepted_invitation');
        $this->assertIsArray($acceptedInvitation);
        $this->assertArrayNotHasKey('code_hash', $acceptedInvitation);
        $this->assertStringNotContainsString($secretCodeHash, (string) $overviewResponse->getContent());
        $this->assertStringNotContainsString('code_hash', (string) $overviewResponse->getContent());
    }

    public function test_tutor_leave_and_replacement_trends_are_strictly_scoped_to_assigned_classes(): void
    {
        $focs = Faculty::query()->where('code', 'FOCS')->firstOrFail();
        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();
        $cohort = Cohort::query()->firstOrFail();
        $level = AcademicLevel::query()->firstOrFail();
        $timetable = Timetable::query()->firstOrFail();
        $venueLab = Venue::query()->where('code', 'DK-B204')->firstOrFail();

        $tutorOngUser = User::query()->where('email', 'tutor.ong@tarc.edu.my')->firstOrFail();
        $tutorOng = Tutor::query()->where('user_id', $tutorOngUser->id)->firstOrFail();
        $offeringIp = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();
        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();

        $ongClass = TeachingClass::query()
            ->where('tutor_id', $tutorOng->id)
            ->where('course_offering_id', $offeringIp->id)
            ->firstOrFail();
        $ongSlot = TimetableSlot::query()->where('class_id', $ongClass->id)->firstOrFail();
        $ongSession = ClassSession::query()->where('timetable_slot_id', $ongSlot->id)->firstOrFail();

        // Create a second tutor, second group, separate student, separate course/offering/class/session
        $otherTutorUser = User::query()->create([
            'name' => 'Dr. Lim Other Tutor',
            'email' => 'tutor.other@tarc.edu.my',
            'password' => Hash::make('password'),
        ]);
        $otherTutorUser->forceFill(['role' => 'tutor', 'status' => 'active'])->save();

        $otherTutor = Tutor::query()->create([
            'user_id' => $otherTutorUser->id,
            'faculty_id' => $focs->id,
            'staff_number' => 'STF-2099',
        ]);

        $otherGroup = AcademicGroup::query()->create([
            'cohort_id' => $cohort->id,
            'academic_level_id' => $level->id,
            'academic_term_id' => $term->id,
            'group_number' => 2,
        ]);

        $otherStudentUser = User::query()->create([
            'name' => 'Other Group Student',
            'email' => 'student.other@tarc.edu.my',
            'password' => Hash::make('password'),
        ]);
        $otherStudentUser->forceFill(['role' => 'student', 'status' => 'active'])->save();

        $otherStudent = Student::query()->create([
            'student_number' => '25WMR99901',
            'user_id' => $otherStudentUser->id,
            'cohort_id' => $cohort->id,
        ]);

        StudentGroup::query()->create([
            'student_id' => $otherStudent->id,
            'academic_term_id' => $term->id,
            'academic_group_id' => $otherGroup->id,
        ]);

        $otherCourse = Course::query()->create([
            'code' => 'BMIT9993',
            'name' => 'Cloud Security',
            'faculty_id' => $focs->id,
        ]);

        $otherOffering = CourseOffering::query()->create([
            'offering_code' => 'BMIT9993-202610',
            'course_id' => $otherCourse->id,
            'academic_term_id' => $term->id,
        ]);

        $otherClass = TeachingClass::query()->create([
            'course_offering_id' => $otherOffering->id,
            'class_code' => 'P9',
            'tutor_id' => $otherTutor->id,
            'class_type' => 'practical',
            'duration_minutes' => 120,
            'sessions_per_week' => 1,
            'required_venue_type' => 'lab',
        ]);

        ClassGroup::query()->create([
            'class_id' => $otherClass->id,
            'academic_group_id' => $otherGroup->id,
        ]);

        $otherSlot = TimetableSlot::query()->create([
            'timetable_id' => $timetable->id,
            'class_id' => $otherClass->id,
            'day_of_week' => 3,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'venue_id' => $venueLab->id,
            'is_locked' => true,
        ]);

        $otherSession = ClassSession::query()->create([
            'timetable_slot_id' => $otherSlot->id,
            'session_date' => '2026-10-21',
            'starts_at' => '2026-10-21 10:00:00',
            'ends_at' => '2026-10-21 12:00:00',
            'status' => 'scheduled',
        ]);

        // Seed LeaveQuota for Tutor Ong's student and Other Tutor's student
        LeaveQuota::query()->create([
            'student_id' => $studentWei->id,
            'academic_term_id' => $term->id,
            'annual_limit' => 10,
            'medical_limit' => 10,
            'emergency_limit' => 5,
            'used_days' => 2,
            'pending_days' => 0,
            'carried_forward_days' => 0,
        ]);

        // 1 LeaveRequest + 1 ClassReplacementRequest belonging to Tutor Ong's scope
        LeaveRequest::query()->create([
            'reference_code' => 'LV-ONG-001',
            'student_id' => $studentWei->id,
            'academic_term_id' => $term->id,
            'course_offering_id' => $offeringIp->id,
            'class_session_id' => $ongSession->id,
            'leave_type' => LeaveRequest::TYPE_MEDICAL,
            'start_date' => '2026-10-15',
            'end_date' => '2026-10-15',
            'total_days' => 1,
            'reason' => 'Clinic medical checkup',
            'status' => LeaveRequest::STATUS_APPROVED,
        ]);

        ClassReplacementRequest::query()->create([
            'reference_code' => 'REP-ONG-001',
            'class_session_id' => $ongSession->id,
            'tutor_id' => $tutorOng->id,
            'course_offering_id' => $offeringIp->id,
            'proposed_venue_id' => $venueLab->id,
            'proposed_date' => '2026-10-24',
            'proposed_start_time' => '09:00:00',
            'proposed_end_time' => '11:00:00',
            'reason' => 'Conference travel makeup class',
            'status' => ClassReplacementRequest::STATUS_APPROVED,
        ]);

        // 2 LeaveRequests + 2 ClassReplacementRequests belonging to the OTHER tutor (must NOT leak!)
        LeaveRequest::query()->create([
            'reference_code' => 'LV-OTHER-001',
            'student_id' => $otherStudent->id,
            'academic_term_id' => $term->id,
            'course_offering_id' => $otherOffering->id,
            'class_session_id' => $otherSession->id,
            'leave_type' => LeaveRequest::TYPE_PERSONAL,
            'start_date' => '2026-10-18',
            'end_date' => '2026-10-18',
            'total_days' => 1,
            'reason' => 'Personal leave in other tutor class',
            'status' => LeaveRequest::STATUS_PENDING,
        ]);

        // Even if the other group's student submits a leave citing Ong's offering, they are NOT in Ong's class group!
        LeaveRequest::query()->create([
            'reference_code' => 'LV-OTHER-002',
            'student_id' => $otherStudent->id,
            'academic_term_id' => $term->id,
            'course_offering_id' => $offeringIp->id,
            'class_session_id' => null,
            'leave_type' => LeaveRequest::TYPE_COMPASSIONATE,
            'start_date' => '2026-10-19',
            'end_date' => '2026-10-19',
            'total_days' => 1,
            'reason' => 'Unenrolled student must not leak into Tutor Ong analytics',
            'status' => LeaveRequest::STATUS_REJECTED,
        ]);

        ClassReplacementRequest::query()->create([
            'reference_code' => 'REP-OTHER-001',
            'class_session_id' => $otherSession->id,
            'tutor_id' => $otherTutor->id,
            'course_offering_id' => $otherOffering->id,
            'proposed_venue_id' => $venueLab->id,
            'proposed_date' => '2026-10-25',
            'proposed_start_time' => '10:00:00',
            'proposed_end_time' => '12:00:00',
            'reason' => 'Other tutor replacement 1',
            'status' => ClassReplacementRequest::STATUS_PENDING,
        ]);

        ClassReplacementRequest::query()->create([
            'reference_code' => 'REP-OTHER-002',
            'class_session_id' => $ongSession->id,
            'tutor_id' => $otherTutor->id,
            'course_offering_id' => $offeringIp->id,
            'proposed_venue_id' => $venueLab->id,
            'proposed_date' => '2026-10-26',
            'proposed_start_time' => '14:00:00',
            'proposed_end_time' => '16:00:00',
            'reason' => 'Other tutor replacement 2 on shared offering must not leak',
            'status' => ClassReplacementRequest::STATUS_PENDING,
        ]);

        $response = $this->withToken(hash('sha256', 'cross-tutor-ong'))
            ->getJson('/api/analytics/leave-replacement-trends')
            ->assertStatus(200)
            ->assertJsonPath('data.data.data_sources.leave', 'eloquent_module3_tutor_scoped')
            ->assertJsonPath('data.data.summary.leave.total', 1)
            ->assertJsonPath('data.data.summary.leave.approved', 1)
            ->assertJsonPath('data.data.summary.leave.pending', 0)
            ->assertJsonPath('data.data.summary.leave.rejected', 0)
            ->assertJsonPath('data.data.summary.replacement.total', 1)
            ->assertJsonPath('data.data.summary.replacement.approved', 1)
            ->assertJsonPath('data.data.summary.replacement.pending', 0);

        $offeringCodes = collect($response->json('data.data.rows'))->pluck('offering_code')->all();
        $this->assertContains('BMIT3173-202610', $offeringCodes);
        $this->assertNotContains('BMIT9993-202610', $offeringCodes);
    }

    public function test_module6_audit_auto_anchors_all_four_module4_and_5_mutations(): void
    {
        Mail::fake();

        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();
        $offeringIp = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();
        $studentWei = Student::query()->with('user')->where('student_number', '25WMR09801')->firstOrFail();
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $adminToken = hash('sha256', 'cross-admin');

        // 1. PUT /api/analytics/policies -> module = analytics, event_type = alert_policy_updated
        $this->withToken($adminToken)
            ->putJson('/api/analytics/policies', [
                'academic_term_id' => $term->id,
                'min_attendance_percentage' => 82.5,
                'late_warning_threshold' => 3,
                'alert_cooldown_days' => 5,
                'is_active' => true,
            ])
            ->assertStatus(200);

        // 2. POST /api/analytics/low-attendance/notify (with fake verified module2_api attendance)
        config()->set('attendchain.integration.modules.attendance.enabled', true);
        Http::fake([
            '127.0.0.1:8002/api/attendance/analytics-summary*' => Http::response([
                'records' => [
                    [
                        'student_id' => $studentWei->id,
                        'student_user_id' => $studentWei->user_id,
                        'student_number' => $studentWei->student_number,
                        'student_name' => $studentWei->name,
                        'student_email' => $studentWei->user?->email,
                        'academic_term_id' => $term->id,
                        'academic_term_code' => $term->code,
                        'faculty_code' => 'FOCS',
                        'programme_code' => 'RSD',
                        'academic_group_label' => 'RSD2S1G1',
                        'course_offering_id' => $offeringIp->id,
                        'offering_code' => $offeringIp->offering_code,
                        'course_code' => 'BMIT3173',
                        'course_name' => 'Integrative Programming',
                        'total_sessions' => 10,
                        'present_count' => 5,
                        'late_count' => 1,
                        'absent_count' => 4,
                        'excused_count' => 0,
                        'attendance_percentage' => 60.0,
                    ],
                ],
            ], 200),
        ]);

        $this->withToken($adminToken)
            ->postJson('/api/analytics/low-attendance/notify', [
                'student_id' => $studentWei->id,
                'course_offering_id' => $offeringIp->id,
                'academic_term_id' => $term->id,
                'force' => true,
            ])
            ->assertStatus(201);

        // 3. POST /api/notifications/dispatch -> module = notifications, event_type = notification_dispatched
        $this->withToken($adminToken)
            ->postJson('/api/notifications/dispatch', [
                'recipient_user_id' => $parentLim->id,
                'student_id' => $studentWei->id,
                'course_offering_id' => $offeringIp->id,
                'event_type' => NotificationRecord::EVENT_ENROLLMENT,
                'channel' => NotificationRecord::CHANNEL_BOTH,
                'subject' => 'Enrolment Confirmation',
                'message' => 'Student enrolled in BMIT3173.',
            ])
            ->assertStatus(201);

        // 4. POST /api/notifications/{id}/retry -> module = notifications, event_type = notification_retried
        $failedNotification = NotificationRecord::query()->create([
            'recipient_user_id' => $parentLim->id,
            'student_id' => $studentWei->id,
            'event_type' => NotificationRecord::EVENT_LEAVE_DECISION,
            'channel' => NotificationRecord::CHANNEL_EMAIL_SES,
            'recipient_email' => $parentLim->email,
            'subject' => 'Leave Decision Retry Test',
            'message' => 'Retrying delivery of approved leave notification.',
            'status' => NotificationRecord::STATUS_FAILED,
            'error_message' => 'Simulated SES timeout',
        ]);

        $this->withToken($adminToken)
            ->postJson("/api/notifications/{$failedNotification->id}/retry")
            ->assertStatus(200)
            ->assertJsonPath('data.data.status', NotificationRecord::STATUS_SENT);

        // Verify all 4 Module 6 Log rows exist, are hash-chained, and blockchain-verified
        $expectedAudits = [
            ['module' => 'analytics', 'event_type' => 'alert_policy_updated'],
            ['module' => 'analytics', 'event_type' => 'low_attendance_alerts_triggered'],
            ['module' => 'notifications', 'event_type' => 'notification_dispatched'],
            ['module' => 'notifications', 'event_type' => 'notification_retried'],
        ];

        $auditLogs = Log::query()->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(4, $auditLogs->count());

        foreach ($expectedAudits as $expected) {
            $log = $auditLogs->first(
                static fn (Log $row): bool => $row->module === $expected['module']
                    && $row->event_type === $expected['event_type']
            );

            $this->assertNotNull(
                $log,
                "Expected Module 6 audit log for module=[{$expected['module']}], event_type=[{$expected['event_type']}]."
            );
            $this->assertNotEmpty($log->payload_hash);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $log->payload_hash);
            $this->assertNotEmpty($log->blockchain_tx_hash);
            $this->assertSame(Log::VERIFICATION_VERIFIED, $log->verification_status);
        }

        // Verify consecutive SHA-256 hash chain linking across the recorded logs
        for ($i = 1; $i < $auditLogs->count(); $i++) {
            $this->assertSame(
                $auditLogs[$i - 1]->payload_hash,
                $auditLogs[$i]->previous_hash,
                'Audit logs must preserve continuous SHA-256 previous_hash chaining.'
            );
        }
    }

    public function test_rate_limiting_ifa_request_id_and_hardened_csv_formula_neutralization(): void
    {
        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();
        $offeringIp = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();
        $studentWei = Student::query()->with('user')->where('student_number', '25WMR09801')->firstOrFail();
        $adminToken = hash('sha256', 'cross-admin');
        $parentLimToken = hash('sha256', 'cross-parent-lim');

        // Clear any rate-limiter state for clean deterministic counting
        $writeKey = 'm4-write:tok:'.substr(hash('sha256', $adminToken), 0, 16);
        RateLimiter::clear($writeKey);

        // 1. Rate limiting: analytics_write = 2 -> 3rd PUT /api/analytics/policies returns 429
        config()->set('attendchain.rate_limits.analytics_write', 2);

        $policyPayload = [
            'academic_term_id' => $term->id,
            'min_attendance_percentage' => 80.0,
            'late_warning_threshold' => 3,
            'alert_cooldown_days' => 7,
            'request_id' => 'ifa-test-req-123',
            'timestamp' => '2026-10-15T10:00:00Z',
        ];

        $this->withToken($adminToken)
            ->withHeader('X-Request-Id', 'ifa-test-req-123')
            ->putJson('/api/analytics/policies', $policyPayload)
            ->assertStatus(200)
            ->assertHeader('X-Request-Id', 'ifa-test-req-123');

        $this->withToken($adminToken)
            ->withHeader('X-Request-Id', 'ifa-test-req-123')
            ->putJson('/api/analytics/policies', $policyPayload)
            ->assertStatus(200)
            ->assertHeader('X-Request-Id', 'ifa-test-req-123');

        $this->withToken($adminToken)
            ->withHeader('X-Request-Id', 'ifa-test-req-123')
            ->putJson('/api/analytics/policies', $policyPayload)
            ->assertStatus(429);

        // 2. IFA X-Request-Id echo and optional request_id/timestamp query validation on Module 4 & 5 endpoints
        $this->withToken($adminToken)
            ->withHeader('X-Request-Id', 'ifa-test-req-123')
            ->getJson('/api/analytics/overview?request_id=ifa-test-req-123&timestamp=2026-10-15T10:00:00Z')
            ->assertStatus(200)
            ->assertHeader('X-Request-Id', 'ifa-test-req-123');

        $this->withToken($parentLimToken)
            ->withHeader('X-Request-Id', 'ifa-test-req-123')
            ->getJson('/api/parent/students?request_id=ifa-test-req-123&timestamp=2026-10-15T10:00:00Z')
            ->assertStatus(200)
            ->assertHeader('X-Request-Id', 'ifa-test-req-123');

        $this->withToken($parentLimToken)
            ->withHeader('X-Request-Id', 'ifa-test-req-123')
            ->getJson('/api/notifications?request_id=ifa-test-req-123&timestamp=2026-10-15T10:00:00Z')
            ->assertStatus(200)
            ->assertHeader('X-Request-Id', 'ifa-test-req-123');

        // 3. Hardened CSV export neutralizes leading-space formulas and sets security + correlation headers
        $maliciousFormulaName = " =CMD|' /C calc'!A0";
        $studentWei->user->update(['name' => $maliciousFormulaName]);

        config()->set('attendchain.integration.modules.attendance.enabled', true);
        Http::fake([
            '127.0.0.1:8002/api/attendance/analytics-summary*' => Http::response([
                'records' => [
                    [
                        'student_id' => $studentWei->id,
                        'student_user_id' => $studentWei->user_id,
                        'student_number' => $studentWei->student_number,
                        'student_name' => $maliciousFormulaName,
                        'student_email' => $studentWei->user?->email,
                        'academic_term_id' => $term->id,
                        'academic_term_code' => $term->code,
                        'faculty_code' => 'FOCS',
                        'programme_code' => 'RSD',
                        'academic_group_label' => 'RSD2S1G1',
                        'course_offering_id' => $offeringIp->id,
                        'offering_code' => $offeringIp->offering_code,
                        'course_code' => 'BMIT3173',
                        'course_name' => 'Integrative Programming',
                        'total_sessions' => 10,
                        'present_count' => 4,
                        'late_count' => 1,
                        'absent_count' => 5,
                        'excused_count' => 0,
                        'attendance_percentage' => 50.0,
                    ],
                ],
            ], 200),
        ]);

        $csvResponse = $this->withToken($adminToken)
            ->withHeader('X-Request-Id', 'ifa-test-req-123')
            ->get('/api/analytics/export?strategy=low_attendance&request_id=ifa-test-req-123&timestamp=2026-10-15T10:00:00Z');

        $csvResponse->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Request-Id', 'ifa-test-req-123');

        $cacheControl = (string) $csvResponse->headers->get('Cache-Control', '');
        $this->assertStringContainsString('no-store', $cacheControl);

        $csvBody = $csvResponse->streamedContent();
        $this->assertStringContainsString("'".$maliciousFormulaName, $csvBody);
        $this->assertStringNotContainsString(",{$maliciousFormulaName},", $csvBody);
    }

    public function test_analytics_and_parent_portal_blade_views_render_safely_without_leaking_secrets(): void
    {
        $jwtSecret = 'sentinel-jwt-secret-must-never-appear-in-blade-111';
        $hmacSecret = 'sentinel-hmac-secret-must-never-appear-in-blade-222';
        $sesSecret = 'sentinel-ses-secret-must-never-appear-in-blade-333';

        config([
            'services.api_jwt_secret' => $jwtSecret,
            'audit_user.security.hmac_secret' => $hmacSecret,
            'services.ses.secret' => $sesSecret,
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.demo_fixtures' => false,
            'attendchain.integration.modules.attendance.enabled' => false,
        ]);

        $analyticsResponse = $this->get('/analytics-portal');
        $analyticsResponse->assertStatus(200)
            ->assertSee('id="tab-panel-analytics"', false)
            ->assertSee('id="tab-panel-parent"', false)
            ->assertSee('id="tab-panel-notifications"', false)
            ->assertSee('id="child-recent-sessions-tbody"', false)
            ->assertSee('id="envelope-inspector"', false)
            ->assertSee('id="mvc-banner"', false)
            ->assertSee('data-initial-tab="analytics"', false)
            ->assertSee('data-module2-mode="verified_local"', false)
            ->assertDontSee($jwtSecret, false)
            ->assertDontSee($hmacSecret, false)
            ->assertDontSee($sesSecret, false);

        config(['attendchain.integration.demo_fixtures' => true]);

        $parentResponse = $this->get('/parent-portal');
        $parentResponse->assertStatus(200)
            ->assertSee('id="tab-panel-analytics"', false)
            ->assertSee('id="tab-panel-parent"', false)
            ->assertSee('id="tab-panel-notifications"', false)
            ->assertSee('id="child-recent-sessions-tbody"', false)
            ->assertSee('id="envelope-inspector"', false)
            ->assertSee('id="mvc-banner"', false)
            ->assertSee('data-initial-tab="parent"', false)
            ->assertSee('data-module2-mode="demo_fixture"', false)
            ->assertDontSee($jwtSecret, false)
            ->assertDontSee($hmacSecret, false)
            ->assertDontSee($sesSecret, false);
    }

    public function test_notifications_index_returns_scoped_unread_count_and_alert_mail_formats_boolean_metadata(): void
    {
        $admin = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $parentTan = User::query()->where('email', 'parent.tan@tarc.edu.my')->firstOrFail();

        // Seed 2 unread + 1 read for Parent Lim
        NotificationRecord::query()->create([
            'recipient_user_id' => $parentLim->id,
            'event_type' => NotificationRecord::EVENT_ENROLLMENT,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $parentLim->email,
            'subject' => 'Lim Unread 1',
            'message' => 'First unread item for Parent Lim.',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
        ]);

        NotificationRecord::query()->create([
            'recipient_user_id' => $parentLim->id,
            'event_type' => NotificationRecord::EVENT_LEAVE_DECISION,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $parentLim->email,
            'subject' => 'Lim Unread 2',
            'message' => 'Second unread item for Parent Lim.',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
        ]);

        NotificationRecord::query()->create([
            'recipient_user_id' => $parentLim->id,
            'event_type' => NotificationRecord::EVENT_LOGIN_ALERT,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $parentLim->email,
            'subject' => 'Lim Already Read',
            'message' => 'Read item must not increment unread_count.',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
            'read_at' => now(),
        ]);

        // Seed 1 unread for Admin and 1 unread for Parent Tan
        NotificationRecord::query()->create([
            'recipient_user_id' => $admin->id,
            'event_type' => NotificationRecord::EVENT_LOGIN_ALERT,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $admin->email,
            'subject' => 'Admin Unread 1',
            'message' => 'Admin unread notification.',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
        ]);

        NotificationRecord::query()->create([
            'recipient_user_id' => $parentTan->id,
            'event_type' => NotificationRecord::EVENT_REPLACEMENT_DECISION,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $parentTan->email,
            'subject' => 'Tan Unread 1',
            'message' => 'Parent Tan unread notification.',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
        ]);

        // 1. User's own inbox returns accurate unread_count even when paginated (per_page=1)
        $this->withToken(hash('sha256', 'cross-parent-lim'))
            ->getJson('/api/notifications?per_page=1')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.unread_count', 2);

        // Non-admin passing scope=all still receives only own unread_count
        $this->withToken(hash('sha256', 'cross-parent-lim'))
            ->getJson('/api/notifications?scope=all')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 2);

        // 2. Faculty Admin scope=mine vs scope=all returns own (1) vs global (4) unread_count
        $this->withToken(hash('sha256', 'cross-admin'))
            ->getJson('/api/notifications?scope=mine')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 1);

        $this->withToken(hash('sha256', 'cross-admin'))
            ->getJson('/api/notifications?scope=all')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 4);

        // 3. Rendering AttendChainAlertMail formats boolean metadata as Yes/No and escapes HTML
        $mailable = new AttendChainAlertMail(
            alertSubject: 'Attendance <b>Notice</b>',
            recipientName: 'Mr. Lim <script>alert(1)</script>',
            eventType: NotificationRecord::EVENT_LOW_ATTENDANCE,
            alertMessage: 'Please review <img src=x onerror=alert(1)> attendance.',
            metadata: [
                'is_below_threshold' => true,
                'cooldown_skipped' => false,
                'notes' => '<script>evil()</script>',
            ],
        );

        $renderedHtml = $mailable->render();

        $this->assertStringContainsString('Is Below Threshold', $renderedHtml);
        $this->assertStringContainsString('Cooldown Skipped', $renderedHtml);
        $this->assertMatchesRegularExpression('/Is Below Threshold\s*<\/td>\s*<td[^>]*>\s*Yes\s*<\/td>/', $renderedHtml);
        $this->assertMatchesRegularExpression('/Cooldown Skipped\s*<\/td>\s*<td[^>]*>\s*No\s*<\/td>/', $renderedHtml);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $renderedHtml);
        $this->assertStringNotContainsString('<script>evil()</script>', $renderedHtml);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $renderedHtml);
        $this->assertStringContainsString('&lt;script&gt;evil()&lt;/script&gt;', $renderedHtml);
    }
}
