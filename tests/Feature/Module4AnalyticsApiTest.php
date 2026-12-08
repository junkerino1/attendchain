<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics Feature Tests
 * Description: Tests REST API authentication, RBAC boundaries, policy management,
 *              analytics strategies, CSV export streaming, and alert cooldown logic.
 */

namespace Tests\Feature;

use App\Contracts\Integration\AnalyticsPolicyGatewayInterface;
use App\Mail\AttendChainAlertMail;
use App\Models\AcademicTerm;
use App\Models\AnalyticsAlertPolicy;
use App\Models\LowAttendanceAlertLog;
use Database\Seeders\AttendChainModule4And5Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Module4AnalyticsApiTest extends TestCase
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

    public function test_unauthenticated_and_invalid_tokens_are_rejected(): void
    {
        $this->getJson('/api/analytics/overview')
            ->assertStatus(401);

        $this->withToken('invalid-token-999')
            ->getJson('/api/analytics/overview')
            ->assertStatus(401);
    }

    public function test_rbac_blocks_parents_and_students_and_restricts_tutors_to_read_only(): void
    {
        $this->withToken(hash('sha256', 'test-parent-lim'))
            ->getJson('/api/analytics/overview')
            ->assertStatus(403);

        $this->withToken(hash('sha256', 'test-student-wei'))
            ->getJson('/api/analytics/low-attendance')
            ->assertStatus(403);

        // Tutor has read access to analytics & policies
        $this->withToken(hash('sha256', 'test-tutor-ong'))
            ->getJson('/api/analytics/overview')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ok');

        $this->withToken(hash('sha256', 'test-tutor-ong'))
            ->getJson('/api/analytics/policies')
            ->assertStatus(200);

        // Tutor cannot modify policy thresholds or trigger mass alerts
        $this->withToken(hash('sha256', 'test-tutor-ong'))
            ->putJson('/api/analytics/policies', [
                'min_attendance_percentage' => 85,
                'late_warning_threshold' => 2,
                'alert_cooldown_days' => 5,
            ])
            ->assertStatus(403);

        $this->withToken(hash('sha256', 'test-tutor-ong'))
            ->postJson('/api/analytics/low-attendance/notify', [])
            ->assertStatus(403);
    }

    public function test_faculty_admin_can_query_all_analytics_endpoints_filters_and_csv_export(): void
    {
        $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/analytics/overview')
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['data' => [
                    'filter',
                    'active_policy',
                    'reports' => ['turn_up', 'low_attendance', 'leave_trends'],
                    'notification_stats' => ['total', 'sent', 'failed', 'low_attendance_sent'],
                ]],
            ]);

        $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/analytics/filters')
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['data' => ['terms', 'faculties', 'course_offerings']],
            ]);

        $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/analytics/turn-up-rates')
            ->assertStatus(200)
            ->assertJsonPath('data.data.strategy', 'turn_up');

        $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/analytics/low-attendance')
            ->assertStatus(200)
            ->assertJsonPath('data.data.strategy', 'low_attendance');

        $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/analytics/leave-replacement-trends')
            ->assertStatus(200)
            ->assertJsonPath('data.data.strategy', 'leave_trends');

        $csvResponse = $this->withToken(hash('sha256', 'test-admin'))
            ->get('/api/analytics/export?strategy=low_attendance');

        $csvResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('student_number', $csvContent);
        $this->assertStringContainsString('25WMR09802', $csvContent);
    }

    public function test_analytics_filter_and_policy_validation_returns_422_on_invalid_input(): void
    {
        $this->withToken(hash('sha256', 'test-admin'))
            ->getJson('/api/analytics/overview?strategy=invalid_strategy&threshold=150&date_from=2026-10-10&date_to=2026-10-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['strategy', 'threshold', 'date_to'], 'data.errors');

        $this->withToken(hash('sha256', 'test-admin'))
            ->putJson('/api/analytics/policies', [
                'min_attendance_percentage' => 120,
                'late_warning_threshold' => 0,
                'alert_cooldown_days' => -1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'min_attendance_percentage',
                'late_warning_threshold',
                'alert_cooldown_days',
            ], 'data.errors');
    }

    public function test_faculty_admin_can_upsert_policy_and_trigger_alerts_with_cooldown_and_force(): void
    {
        Mail::fake();

        $term = AcademicTerm::query()->firstOrFail();

        $this->withToken(hash('sha256', 'test-admin'))
            ->putJson('/api/analytics/policies', [
                'academic_term_id' => $term->id,
                'min_attendance_percentage' => 82.5,
                'late_warning_threshold' => 2,
                'alert_cooldown_days' => 7,
                'is_active' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.data.min_attendance_percentage', 82.5)
            ->assertJsonPath('data.data.alert_cooldown_days', 7);

        // Supply deterministic attendance through a controlled Module 2 response.
        $filter = new \App\DTOs\AnalyticsFilter(academicTermId: $term->id);
        $enrollments = app(\App\Contracts\Integration\AcademicStructureGatewayInterface::class)->getEnrollmentRows($filter);
        $records = app(\App\Contracts\Integration\AttendanceDataGatewayInterface::class)->getAttendanceSummaries($filter, $enrollments)['records'];
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['records' => $records], 200)]);
        config(['attendchain.integration.modules.attendance.enabled' => true]);

        // First trigger sends mail via Observer pipeline and records cooldown logs
        $firstRun = $this->withToken(hash('sha256', 'test-admin'))
            ->postJson('/api/analytics/low-attendance/notify', [
                'academic_term_id' => $term->id,
            ]);

        $firstRun->assertStatus(201)
            ->assertJsonPath('data.status', 'ok');

        $this->assertGreaterThan(0, $firstRun->json('data.data.evaluated_at_risk'));
        $this->assertGreaterThan(0, $firstRun->json('data.data.notifications_created'));
        $this->assertGreaterThan(0, LowAttendanceAlertLog::query()->count());
        Mail::assertSent(AttendChainAlertMail::class);

        // Second immediate trigger without force skips notifications due to cooldown
        $secondRun = $this->withToken(hash('sha256', 'test-admin'))
            ->postJson('/api/analytics/low-attendance/notify', [
                'academic_term_id' => $term->id,
            ]);

        $secondRun->assertStatus(200)
            ->assertJsonPath('data.data.notifications_created', 0);
        $this->assertGreaterThan(0, $secondRun->json('data.data.skipped_cooldown'));

        // Forced trigger overrides cooldown
        $forcedRun = $this->withToken(hash('sha256', 'test-admin'))
            ->postJson('/api/analytics/low-attendance/notify', [
                'academic_term_id' => $term->id,
                'force' => true,
            ]);

        $forcedRun->assertStatus(201);
        $this->assertGreaterThan(0, $forcedRun->json('data.data.notifications_created'));
    }

    public function test_scheduled_low_attendance_command_skips_unverified_and_runs_with_verified_data(): void
    {
        Mail::fake();

        // Without Module 2 enabled, the command skips safely with exit code 0
        $this->artisan('attendchain:check-low-attendance')
            ->expectsOutputToContain('Low-attendance alert check skipped')
            ->assertExitCode(0);

        $term = AcademicTerm::query()->firstOrFail();
        $filter = new \App\DTOs\AnalyticsFilter(academicTermId: $term->id);
        $enrollments = app(\App\Contracts\Integration\AcademicStructureGatewayInterface::class)->getEnrollmentRows($filter);
        $records = app(\App\Contracts\Integration\AttendanceDataGatewayInterface::class)->getAttendanceSummaries($filter, $enrollments)['records'];

        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['records' => $records], 200)]);
        config(['attendchain.integration.modules.attendance.enabled' => true]);

        $this->artisan('attendchain:check-low-attendance', ['--term' => (string) $term->id])
            ->expectsOutputToContain('Low-attendance check completed')
            ->assertExitCode(0);

        $this->assertGreaterThan(0, LowAttendanceAlertLog::query()->count());
        Mail::assertSent(AttendChainAlertMail::class);
    }

    public function test_effective_alert_policy_endpoint_supports_internal_service_and_all_roles_with_http_gateway_fallback(): void
    {
        $this->getJson('/api/analytics/policies/effective')->assertStatus(401);

        $term = AcademicTerm::query()->firstOrFail();
        AnalyticsAlertPolicy::query()->updateOrCreate(
            ['academic_term_id' => $term->id],
            [
                'min_attendance_percentage' => 88.5,
                'late_warning_threshold' => 4,
                'alert_cooldown_days' => 5,
                'is_active' => true,
            ]
        );

        $this->withToken('test-internal-token')
            ->getJson('/api/analytics/policies/effective?academic_term_id=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['academic_term_id'], 'data.errors');

        foreach ([
            'test-internal-token',
            hash('sha256', 'test-admin'),
            hash('sha256', 'test-tutor-ong'),
            hash('sha256', 'test-student-wei'),
            hash('sha256', 'test-parent-lim'),
        ] as $token) {
            $this->withToken($token)
                ->getJson("/api/analytics/policies/effective?academic_term_id={$term->id}")
                ->assertStatus(200)
                ->assertJsonPath('data.status', 'ok')
                ->assertJsonPath('data.data.academic_term_id', $term->id)
                ->assertJsonPath('data.data.min_attendance_percentage', 88.5)
                ->assertJsonPath('data.data.late_warning_threshold', 4)
                ->assertJsonPath('data.data.alert_cooldown_days', 5);
        }

        // Verify AnalyticsPolicyGatewayInterface consumes HTTP endpoint when enabled and falls back cleanly on HTTP errors.
        config([
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.analytics.enabled' => true,
            'attendchain.integration.modules.analytics.base_url' => 'http://127.0.0.1:8004',
            'attendchain.integration.modules.analytics.endpoints.effective_policy' => '/api/analytics/policies/effective',
        ]);

        Http::fake([
            '127.0.0.1:8004/api/analytics/policies/effective*' => Http::response([
                'status' => 200,
                'success' => true,
                'message' => 'OK',
                'data' => [
                    'status' => 'ok',
                    'data' => [
                        'policy_id' => 99,
                        'academic_term_id' => $term->id,
                        'min_attendance_percentage' => 91.0,
                        'late_warning_threshold' => 2,
                        'alert_cooldown_days' => 3,
                    ],
                ],
                'meta' => ['timestamp' => '2026-12-08T00:00:00Z'],
            ], 200),
        ]);

        /** @var AnalyticsPolicyGatewayInterface $policyGateway */
        $policyGateway = $this->app->make(AnalyticsPolicyGatewayInterface::class);
        $remotePolicy = $policyGateway->getEffectivePolicy($term->id);
        $this->assertSame('module4_api', $policyGateway->sourceName());
        $this->assertSame(91.0, $remotePolicy['min_attendance_percentage']);
        $this->assertSame(2, $remotePolicy['late_warning_threshold']);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            '127.0.0.1:8004/api/analytics/policies/effective*' => Http::response(['message' => 'Unavailable'], 503),
        ]);

        $fallbackPolicy = $policyGateway->getEffectivePolicy($term->id);
        $this->assertSame('eloquent_orm', $policyGateway->sourceName());
        $this->assertSame(88.5, $fallbackPolicy['min_attendance_percentage']);
    }
}
