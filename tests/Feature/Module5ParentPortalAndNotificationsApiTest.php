<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management Feature Tests
 * Description: Verifies Parent BOLA/IDOR enforcement, notification inbox scoping, read-all
 *              action, inter-module dispatch webhook auth, AWS SES retry, HTTP gateway proxy
 *              consumption, and CORS preflight headers for standalone SPA integration.
 */

namespace Tests\Feature;

use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\Contracts\Integration\LeaveDataGatewayInterface;
use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Mail\AttendChainAlertMail;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\User;
use App\DTOs\AnalyticsFilter;
use App\Services\Attendance\AttendanceReportingService;
use Database\Seeders\AttendChainModule4And5Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Module5ParentPortalAndNotificationsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.api_jwt_secret' => str_repeat('b', 64), 'attendchain.integration.mode' => 'auto', 'attendchain.integration.modules.attendance.enabled' => false, 'attendchain.integration.modules.leave.enabled' => false, 'attendchain.integration.modules.course_timetable.enabled' => false, 'attendchain.integration.demo_fixtures' => true, 'attendchain.integration.internal_api_token' => 'test-internal-token', 'attendchain.mail.mailer' => 'array']);
        $this->seed(AttendChainModule4And5Seeder::class);
        foreach (['admin' => 'admin@tarc.edu.my', 'parent-lim' => 'parent.lim@tarc.edu.my', 'parent-tan' => 'parent.tan@tarc.edu.my', 'student-wei' => 'student.wei@tarc.edu.my', 'tutor-ong' => 'tutor.ong@tarc.edu.my'] as $key => $email) {
            \App\Models\User::where('email', $email)->firstOrFail()->forceFill(['api_token_hash' => hash('sha256', hash('sha256', 'test-'.$key))])->save();
        }
    }

    public function test_parent_portal_enforces_role_and_bola_idor_boundaries(): void
    {
        // Admin and Student cannot access Parent Portal routes
        $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/parent/students')
            ->assertStatus(403);

        $this->withToken(hash('sha256', 'test-student-wei'))
            ->getJson('/api/parent/students')
            ->assertStatus(403);

        // Parent Lim sees ONLY her two linked students (25WMR09801, 25WMR09802)
        $studentsResponse = $this->withToken(hash('sha256', 'test-parent-lim'))
            ->getJson('/api/parent/students')
            ->assertStatus(200);

        $returnedNumbers = collect($studentsResponse->json('data.data'))->pluck('student_number')->all();
        $this->assertEqualsCanonicalizing(['25WMR09801', '25WMR09802'], $returnedNumbers);

        $linkedStudent = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $unlinkedStudent = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        // Linked student overview succeeds
        $this->withToken(hash('sha256', 'test-parent-lim'))
            ->getJson("/api/parent/students/{$linkedStudent->id}/overview")
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['data' => [
                    'student',
                    'policy',
                    'overall_attendance_percentage',
                    'is_below_threshold',
                    'course_attendance',
                    'recent_sessions',
                    'weekly_timetable',
                    'leave_overview',
                    'recent_alerts',
                    'data_sources',
                ]],
            ]);

        // Unlinked student overview MUST be denied with 403 Forbidden (BOLA/IDOR check)
        $this->withToken(hash('sha256', 'test-parent-lim'))
            ->getJson("/api/parent/students/{$unlinkedStudent->id}/overview")
            ->assertStatus(403);
    }

    public function test_notification_inbox_scoping_mark_read_bola_and_read_all(): void
    {
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $admin = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();

        $limUnread = NotificationRecord::query()->create([
            'recipient_user_id' => $parentLim->id,
            'event_type' => NotificationRecord::EVENT_LOW_ATTENDANCE,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $parentLim->email,
            'subject' => 'Unread Alert For Parent Lim',
            'message' => 'Test unread notification body',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
        ]);

        $adminUnread = NotificationRecord::query()->create([
            'recipient_user_id' => $admin->id,
            'event_type' => NotificationRecord::EVENT_LOGIN_ALERT,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $admin->email,
            'subject' => 'Unread Admin Security Alert',
            'message' => 'Admin sign-in alert',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
        ]);

        // Non-admin passing scope=all is still restricted to own notifications
        $limIndex = $this->withToken(hash('sha256', 'test-parent-lim'))
            ->getJson('/api/notifications?scope=all')
            ->assertStatus(200);

        $recipientIds = collect($limIndex->json('data.data'))->pluck('recipient_user_id')->unique()->all();
        $this->assertSame([$parentLim->id], $recipientIds);

        // Parent Tan cannot mark Parent Lim's notification as read (BOLA 403)
        $this->withToken(hash('sha256', 'test-parent-tan'))
            ->patchJson("/api/notifications/{$limUnread->id}/read")
            ->assertStatus(403);

        // Parent Lim can mark her own notification read
        $this->withToken(hash('sha256', 'test-parent-lim'))
            ->patchJson("/api/notifications/{$limUnread->id}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.data.is_read', true);

        // Mark all read updates only Parent Lim's remaining unread items, leaving Admin unread intact
        NotificationRecord::query()->create([
            'recipient_user_id' => $parentLim->id,
            'event_type' => NotificationRecord::EVENT_ENROLLMENT,
            'channel' => NotificationRecord::CHANNEL_IN_APP,
            'recipient_email' => $parentLim->email,
            'subject' => 'Second Unread Alert',
            'message' => 'Should be marked read in bulk',
            'status' => NotificationRecord::STATUS_SENT,
            'sent_at' => now(),
        ]);

        $expectedUnread = NotificationRecord::query()->forRecipient($parentLim->id)->unread()->count();
        $this->assertGreaterThanOrEqual(1, $expectedUnread);

        $this->withToken(hash('sha256', 'test-parent-lim'))
            ->postJson('/api/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('data.data.updated_count', $expectedUnread);

        $this->assertSame(0, NotificationRecord::query()->forRecipient($parentLim->id)->unread()->count());
        $this->assertNull($adminUnread->fresh()->read_at);

        // Faculty Admin with scope=all sees notifications across recipients
        $adminIndex = $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/notifications?scope=all')
            ->assertStatus(200);
        $this->assertGreaterThan(1, count(collect($adminIndex->json('data.data'))->pluck('recipient_user_id')->unique()));
    }

    public function test_inter_module_dispatch_sanitization_observer_ses_and_retry(): void
    {
        Mail::fake();

        $parentTan = User::query()->where('email', 'parent.tan@tarc.edu.my')->firstOrFail();
        $studentTan = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        // Parents and students are blocked from calling dispatch endpoint
        $this->withToken(hash('sha256', 'test-parent-tan'))
            ->postJson('/api/notifications/dispatch', [
                'recipient_user_id' => $parentTan->id,
                'event_type' => NotificationRecord::EVENT_LEAVE_DECISION,
                'subject' => 'Test',
                'message' => 'Body',
            ])
            ->assertStatus(403);

        // Internal service token can dispatch notification with sanitization + SES Mail delivery
        $internalToken = (string) config('attendchain.integration.internal_api_token');

        $dispatchResponse = $this->withToken($internalToken)
            ->postJson('/api/notifications/dispatch', [
                'recipient_user_id' => $parentTan->id,
                'student_id' => $studentTan->id,
                'leave_request_id' => 42,
                'event_type' => NotificationRecord::EVENT_LEAVE_DECISION,
                'channel' => NotificationRecord::CHANNEL_BOTH,
                'subject' => "Leave Approved\r\nBcc: evil@attacker.test",
                'message' => '<script>alert(1)</script>Medical leave approved for Tan Zhi Hao.',
                'metadata' => ['leave_days' => 2],
            ]);

        $dispatchResponse->assertStatus(201)
            ->assertJsonPath('data.data.status', NotificationRecord::STATUS_SENT)
            ->assertJsonPath('data.data.leave_request_id', 42);

        $subject = (string) $dispatchResponse->json('data.data.subject');
        $message = (string) $dispatchResponse->json('data.data.message');
        $this->assertStringNotContainsString("\r", $subject);
        $this->assertStringNotContainsString("\n", $subject);
        $this->assertStringNotContainsString('<script>', $message);
        $this->assertStringContainsString('Medical leave approved', $message);

        Mail::assertSent(AttendChainAlertMail::class);

        // Failed notification retry flow (Admin only)
        $failedRecord = NotificationRecord::query()->create([
            'recipient_user_id' => $parentTan->id,
            'event_type' => NotificationRecord::EVENT_REPLACEMENT_DECISION,
            'channel' => NotificationRecord::CHANNEL_EMAIL_SES,
            'recipient_email' => $parentTan->email,
            'subject' => 'Replacement Class Scheduled',
            'message' => 'Saturday 10:00 AM at DK1',
            'status' => NotificationRecord::STATUS_FAILED,
            'error_message' => 'Simulated transient SES timeout',
        ]);

        $this->withToken(hash('sha256', 'test-parent-tan'))
            ->postJson("/api/notifications/{$failedRecord->id}/retry")
            ->assertStatus(403);

        $this->withToken(hash('sha256', 'test-admin'))
            ->postJson("/api/notifications/{$failedRecord->id}/retry")
            ->assertStatus(200)
            ->assertJsonPath('data.data.status', NotificationRecord::STATUS_SENT)
            ->assertJsonPath('data.data.error_message', null);
    }

    public function test_http_proxy_consumes_teammate_module_apis_when_http_mode_enabled(): void
    {
        config()->set('attendchain.integration.mode', 'http');
        config()->set('attendchain.integration.modules.attendance.enabled', true);
        config()->set('attendchain.integration.modules.leave.enabled', true);
        config()->set('attendchain.integration.modules.user.enabled', true);

        $user = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();

        Http::fake([
            '127.0.0.1:8002/api/attendance/analytics-summary*' => Http::response([
                'records' => [
                    [
                        'student_id' => 1,
                        'course_offering_id' => 1,
                        'total_sessions' => 10,
                        'present_count' => 9,
                        'late_count' => 1,
                        'absent_count' => 0,
                        'excused_count' => 0,
                        'attendance_percentage' => 100.0,
                    ],
                ],
            ], 200),
            '127.0.0.1:8003/api/leaves/analytics-trends*' => Http::response([
                'leave_summary' => ['total' => 5, 'approved' => 4, 'rejected' => 0, 'pending' => 1, 'approval_rate' => 80.0],
                'replacement_summary' => ['total' => 2, 'approved' => 2, 'pending' => 0],
                'monthly_trends' => [['month' => '2026-10', 'leave_requests' => 5, 'replacements' => 2]],
                'by_course' => [],
            ], 200),
            '127.0.0.1:8007/api/users/role*' => Http::response([
                'role' => 'faculty_admin',
            ], 200),
        ]);

        /** @var AttendanceDataGatewayInterface $attendanceGateway */
        $attendanceGateway = $this->app->make(AttendanceDataGatewayInterface::class);
        $attendanceSummary = $attendanceGateway->getAttendanceSummaries(new AnalyticsFilter(), collect());
        $this->assertSame('module2_api', $attendanceSummary['source']);
        $this->assertCount(1, $attendanceSummary['records']);

        /** @var LeaveDataGatewayInterface $leaveGateway */
        $leaveGateway = $this->app->make(LeaveDataGatewayInterface::class);
        $leaveTrends = $leaveGateway->getLeaveAndReplacementTrends(new AnalyticsFilter());
        $this->assertSame('module3_api', $leaveTrends['source']);
        $this->assertSame(5, $leaveTrends['leave_summary']['total']);

        /** @var UserAccessGatewayInterface $userGateway */
        $userGateway = $this->app->make(UserAccessGatewayInterface::class);
        $this->assertSame('faculty_admin', $userGateway->resolveRole($user));
        $this->assertSame('module7_api', $userGateway->sourceName());

        Http::assertSent(function ($request): bool {
            return $request->hasHeader('Authorization', 'Bearer '.config('attendchain.integration.internal_api_token'));
        });
    }

    public function test_cors_headers_allow_standalone_react_frontend_origin(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ])->options('/api/analytics/overview');

        $response->assertStatus(204);
        $this->assertSame('http://localhost:3000', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_login_and_enrollment_alerts_dispatch_to_student_and_linked_parents(): void
    {
        Mail::fake();

        $studentWei = Student::query()->with('user')->where('student_number', '25WMR09801')->firstOrFail();
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $offering = \App\Models\CourseOffering::query()->firstOrFail();

        /** @var \App\Services\Notifications\NotificationDispatchService $service */
        $service = app(\App\Services\Notifications\NotificationDispatchService::class);

        $loginRecord = $service->dispatchLoginAlert($parentLim, '203.0.113.10', 'Chrome/131.0');
        $this->assertSame(NotificationRecord::EVENT_LOGIN_ALERT, $loginRecord->event_type);
        $this->assertSame($parentLim->id, $loginRecord->recipient_user_id);
        $this->assertSame(NotificationRecord::STATUS_SENT, $loginRecord->status);
        $this->assertStringContainsString('203.0.113.10', $loginRecord->message);

        $enrollmentRecords = $service->dispatchEnrollmentAlert($studentWei, $offering, 'RSD2S1G1');
        $this->assertCount(2, $enrollmentRecords);
        $recipientIds = collect($enrollmentRecords)->pluck('recipient_user_id')->all();
        $this->assertEqualsCanonicalizing([$studentWei->user_id, $parentLim->id], $recipientIds);
        foreach ($enrollmentRecords as $record) {
            $this->assertSame(NotificationRecord::EVENT_ENROLLMENT, $record->event_type);
            $this->assertSame(NotificationRecord::STATUS_SENT, $record->status);
            $this->assertStringContainsString('RSD2S1G1', $record->message);
        }

        Mail::assertSent(AttendChainAlertMail::class, 3);
    }

    public function test_google_login_controller_dispatches_module5_login_alert_after_sign_in(): void
    {
        Mail::fake();
        config(['services.google.staff_hosted_domain' => 'tarc.edu.my']);

        $admin = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();
        $admin->forceFill(['role' => 'admin', 'status' => 'active'])->save();

        $this->instance(\App\Services\GoogleIdentity::class, new class extends \App\Services\GoogleIdentity
        {
            public function verify(string $credential): \stdClass
            {
                return (object) [
                    'sub' => 'google-sub-admin-001',
                    'email' => 'admin@tarc.edu.my',
                    'hd' => 'tarc.edu.my',
                    'email_verified' => true,
                ];
            }
        });

        $response = $this->withHeaders(['User-Agent' => 'AttendChain-Test-Browser/1.0'])
            ->postJson('/api/auth/google', ['credential' => 'mock-google-id-token']);

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('data.access_token'));

        $alert = NotificationRecord::query()
            ->where('recipient_user_id', $admin->id)
            ->where('event_type', NotificationRecord::EVENT_LOGIN_ALERT)
            ->latest('id')
            ->first();

        $this->assertNotNull($alert);
        $this->assertSame(NotificationRecord::STATUS_SENT, $alert->status);
        $this->assertSame('AttendChain-Test-Browser/1.0', $alert->metadata['user_agent'] ?? null);
        $this->assertNotEmpty($alert->metadata['ip_address'] ?? null);
        Mail::assertSent(AttendChainAlertMail::class, 1);
    }

    public function test_academic_setup_students_endpoint_dispatches_module5_enrollment_alerts_for_new_students_only(): void
    {
        Mail::fake();

        $admin = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();
        $admin->forceFill(['role' => 'admin', 'status' => 'active'])->save();

        $studentWei = Student::query()->with('user')->where('student_number', '25WMR09801')->firstOrFail();
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $existingGroup = \App\Models\AcademicGroup::query()
            ->where('cohort_id', $studentWei->cohort_id)
            ->firstOrFail();

        $newTerm = \App\Models\AcademicTerm::query()->create([
            'code' => '202705',
            'start_date' => '2027-05-01',
            'end_date' => '2027-08-31',
        ]);

        $newGroup = \App\Models\AcademicGroup::query()->create([
            'cohort_id' => $studentWei->cohort_id,
            'academic_level_id' => $existingGroup->academic_level_id,
            'academic_term_id' => $newTerm->id,
            'group_number' => 1,
        ]);

        $beforeMaxId = (int) NotificationRecord::query()->max('id');
        $beforeCount = NotificationRecord::query()
            ->where('event_type', NotificationRecord::EVENT_ENROLLMENT)
            ->count();

        $firstResponse = $this->withToken(hash('sha256', 'test-admin'))
            ->postJson('/api/programme/students', [
                'academic_group_id' => $newGroup->id,
                'student_numbers' => ['25WMR09801'],
            ]);

        $firstResponse->assertStatus(200)
            ->assertJsonPath('data.added_count', 1);

        $newAlerts = NotificationRecord::query()
            ->where('id', '>', $beforeMaxId)
            ->where('event_type', NotificationRecord::EVENT_ENROLLMENT)
            ->where('student_id', $studentWei->id)
            ->get();

        $this->assertCount(2, $newAlerts);
        $this->assertEqualsCanonicalizing(
            [$studentWei->user_id, $parentLim->id],
            $newAlerts->pluck('recipient_user_id')->all()
        );
        foreach ($newAlerts as $alert) {
            $this->assertSame(NotificationRecord::STATUS_SENT, $alert->status);
            $this->assertSame('202705', $alert->metadata['term_code'] ?? null);
            $this->assertStringContainsString('202705', $alert->message);
            $this->assertStringNotContainsString('[Group:', $alert->message);
        }
        Mail::assertSent(AttendChainAlertMail::class, 2);

        // Idempotent re-submission (added_count = 0) must NOT dispatch duplicate alerts.
        $secondResponse = $this->withToken(hash('sha256', 'test-admin'))
            ->postJson('/api/programme/students', [
                'academic_group_id' => $newGroup->id,
                'student_numbers' => ['25WMR09801'],
            ]);

        $secondResponse->assertStatus(200)
            ->assertJsonPath('data.added_count', 0);

        $this->assertSame(
            $beforeCount + 2,
            NotificationRecord::query()->where('event_type', NotificationRecord::EVENT_ENROLLMENT)->count()
        );
        Mail::assertSent(AttendChainAlertMail::class, 2);
    }

    public function test_module5_parent_portal_and_module2_student_overview_consume_module4_effective_policy_over_http(): void
    {
        config([
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.analytics.enabled' => true,
            'attendchain.integration.modules.analytics.base_url' => 'http://127.0.0.1:8004',
            'attendchain.integration.modules.analytics.endpoints.effective_policy' => '/api/analytics/policies/effective',
        ]);

        Http::fake([
            '127.0.0.1:8004/api/analytics/policies/effective*' => Http::response([
                'status' => 'ok',
                'data' => [
                    'policy_id' => 77,
                    'academic_term_id' => null,
                    'min_attendance_percentage' => 87.5,
                    'late_warning_threshold' => 2,
                    'alert_cooldown_days' => 4,
                ],
            ], 200),
        ]);

        $linkedStudent = Student::query()->where('student_number', '25WMR09801')->firstOrFail();

        $portalResponse = $this->withToken(hash('sha256', 'test-parent-lim'))
            ->getJson("/api/parent/students/{$linkedStudent->id}/overview");

        $portalResponse->assertStatus(200)
            ->assertJsonPath('data.data.policy.min_attendance_percentage', 87.5)
            ->assertJsonPath('data.data.policy.late_warning_threshold', 2)
            ->assertJsonPath('data.data.data_sources.policy', 'module4_api');

        $studentWei = User::query()->where('email', 'student.wei@tarc.edu.my')->firstOrFail();
        $attendanceOverview = $this->app->make(AttendanceReportingService::class)
            ->studentOverview($studentWei, []);

        $this->assertSame(87.5, (float) ($attendanceOverview['overall']['threshold'] ?? 0));

        Http::assertSentCount(2);
    }
}
