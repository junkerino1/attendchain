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
use App\Patterns\Strategy\DTO\AnalyticsFilter;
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
        $this->seed(AttendChainModule4And5Seeder::class);
    }

    public function test_parent_portal_enforces_role_and_bola_idor_boundaries(): void
    {
        // Admin and Student cannot access Parent Portal routes
        $this->withToken('demo-admin-token')
            ->getJson('/api/v1/parent/students')
            ->assertStatus(403);

        $this->withToken('demo-student-wei-token')
            ->getJson('/api/v1/parent/students')
            ->assertStatus(403);

        // Parent Lim sees ONLY her two linked students (25WMR09801, 25WMR09802)
        $studentsResponse = $this->withToken('demo-parent-lim-token')
            ->getJson('/api/v1/parent/students')
            ->assertStatus(200);

        $returnedNumbers = collect($studentsResponse->json('data'))->pluck('student_number')->all();
        $this->assertEqualsCanonicalizing(['25WMR09801', '25WMR09802'], $returnedNumbers);

        $linkedStudent = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $unlinkedStudent = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        // Linked student overview succeeds
        $this->withToken('demo-parent-lim-token')
            ->getJson("/api/v1/parent/students/{$linkedStudent->id}/overview")
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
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
                ],
            ]);

        // Unlinked student overview MUST be denied with 403 Forbidden (BOLA/IDOR check)
        $this->withToken('demo-parent-lim-token')
            ->getJson("/api/v1/parent/students/{$unlinkedStudent->id}/overview")
            ->assertStatus(403);
    }

    public function test_notification_inbox_scoping_mark_read_bola_and_read_all(): void
    {
        $parentLim = User::query()->where('email', 'parent.lim@tarumt.edu.my')->firstOrFail();
        $admin = User::query()->where('email', 'admin@tarumt.edu.my')->firstOrFail();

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
        $limIndex = $this->withToken('demo-parent-lim-token')
            ->getJson('/api/v1/notifications?scope=all')
            ->assertStatus(200);

        $recipientIds = collect($limIndex->json('data'))->pluck('recipient_user_id')->unique()->all();
        $this->assertSame([$parentLim->id], $recipientIds);

        // Parent Tan cannot mark Parent Lim's notification as read (BOLA 403)
        $this->withToken('demo-parent-tan-token')
            ->patchJson("/api/v1/notifications/{$limUnread->id}/read")
            ->assertStatus(403);

        // Parent Lim can mark her own notification read
        $this->withToken('demo-parent-lim-token')
            ->patchJson("/api/v1/notifications/{$limUnread->id}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.is_read', true);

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

        $this->withToken('demo-parent-lim-token')
            ->postJson('/api/v1/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('data.updated_count', $expectedUnread);

        $this->assertSame(0, NotificationRecord::query()->forRecipient($parentLim->id)->unread()->count());
        $this->assertNull($adminUnread->fresh()->read_at);

        // Faculty Admin with scope=all sees notifications across recipients
        $adminIndex = $this->withToken('demo-admin-token')
            ->getJson('/api/v1/notifications?scope=all')
            ->assertStatus(200);
        $this->assertGreaterThan(1, count(collect($adminIndex->json('data'))->pluck('recipient_user_id')->unique()));
    }

    public function test_inter_module_dispatch_sanitization_observer_ses_and_retry(): void
    {
        Mail::fake();

        $parentTan = User::query()->where('email', 'parent.tan@tarumt.edu.my')->firstOrFail();
        $studentTan = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        // Parents and students are blocked from calling dispatch endpoint
        $this->withToken('demo-parent-tan-token')
            ->postJson('/api/v1/notifications/dispatch', [
                'recipient_user_id' => $parentTan->id,
                'event_type' => NotificationRecord::EVENT_LEAVE_DECISION,
                'subject' => 'Test',
                'message' => 'Body',
            ])
            ->assertStatus(403);

        // Internal service token can dispatch notification with sanitization + SES Mail delivery
        $internalToken = (string) config('attendchain.integration.internal_api_token');

        $dispatchResponse = $this->withToken($internalToken)
            ->postJson('/api/v1/notifications/dispatch', [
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
            ->assertJsonPath('data.status', NotificationRecord::STATUS_SENT)
            ->assertJsonPath('data.leave_request_id', 42);

        $subject = (string) $dispatchResponse->json('data.subject');
        $message = (string) $dispatchResponse->json('data.message');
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

        $this->withToken('demo-parent-tan-token')
            ->postJson("/api/v1/notifications/{$failedRecord->id}/retry")
            ->assertStatus(403);

        $this->withToken('demo-admin-token')
            ->postJson("/api/v1/notifications/{$failedRecord->id}/retry")
            ->assertStatus(200)
            ->assertJsonPath('data.status', NotificationRecord::STATUS_SENT)
            ->assertJsonPath('data.error_message', null);
    }

    public function test_http_proxy_consumes_teammate_module_apis_when_http_mode_enabled(): void
    {
        config()->set('attendchain.integration.mode', 'http');
        config()->set('attendchain.integration.modules.attendance.enabled', true);
        config()->set('attendchain.integration.modules.leave.enabled', true);
        config()->set('attendchain.integration.modules.user.enabled', true);

        $user = User::query()->where('email', 'admin@tarumt.edu.my')->firstOrFail();

        Http::fake([
            '127.0.0.1:8002/api/v1/attendance/analytics-summary*' => Http::response([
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
            '127.0.0.1:8003/api/v1/leaves/analytics-trends*' => Http::response([
                'leave_summary' => ['total' => 5, 'approved' => 4, 'rejected' => 0, 'pending' => 1, 'approval_rate' => 80.0],
                'replacement_summary' => ['total' => 2, 'approved' => 2, 'pending' => 0],
                'monthly_trends' => [['month' => '2026-10', 'leave_requests' => 5, 'replacements' => 2]],
                'by_course' => [],
            ], 200),
            '127.0.0.1:8007/api/v1/users/role*' => Http::response([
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
        ])->options('/api/v1/analytics/overview');

        $response->assertStatus(204);
        $this->assertSame('http://localhost:3000', $response->headers->get('Access-Control-Allow-Origin'));
    }
}
