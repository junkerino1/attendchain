<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics Feature Tests
 * Description: Tests REST API authentication, RBAC boundaries, policy management,
 *              analytics strategies, CSV export streaming, and alert cooldown logic.
 */

namespace Tests\Feature;

use App\Mail\AttendChainAlertMail;
use App\Models\AcademicTerm;
use App\Models\LowAttendanceAlertLog;
use Database\Seeders\AttendChainModule4And5Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Module4AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AttendChainModule4And5Seeder::class);
    }

    public function test_unauthenticated_and_invalid_tokens_are_rejected(): void
    {
        $this->getJson('/api/v1/analytics/overview')
            ->assertStatus(401);

        $this->withToken('invalid-token-999')
            ->getJson('/api/v1/analytics/overview')
            ->assertStatus(401);
    }

    public function test_rbac_blocks_parents_and_students_and_restricts_tutors_to_read_only(): void
    {
        $this->withToken('demo-parent-lim-token')
            ->getJson('/api/v1/analytics/overview')
            ->assertStatus(403);

        $this->withToken('demo-student-wei-token')
            ->getJson('/api/v1/analytics/low-attendance')
            ->assertStatus(403);

        // Tutor has read access to analytics & policies
        $this->withToken('demo-tutor-ong-token')
            ->getJson('/api/v1/analytics/overview')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok');

        $this->withToken('demo-tutor-ong-token')
            ->getJson('/api/v1/analytics/policies')
            ->assertStatus(200);

        // Tutor cannot modify policy thresholds or trigger mass alerts
        $this->withToken('demo-tutor-ong-token')
            ->putJson('/api/v1/analytics/policies', [
                'min_attendance_percentage' => 85,
                'late_warning_threshold' => 2,
                'alert_cooldown_days' => 5,
            ])
            ->assertStatus(403);

        $this->withToken('demo-tutor-ong-token')
            ->postJson('/api/v1/analytics/low-attendance/notify', [])
            ->assertStatus(403);
    }

    public function test_faculty_admin_can_query_all_analytics_endpoints_filters_and_csv_export(): void
    {
        $this->withToken('demo-admin-token')
            ->getJson('/api/v1/analytics/overview')
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    'filter',
                    'active_policy',
                    'reports' => ['turn_up', 'low_attendance', 'leave_trends'],
                    'notification_stats' => ['total', 'sent', 'failed', 'low_attendance_sent'],
                ],
            ]);

        $this->withToken('demo-admin-token')
            ->getJson('/api/v1/analytics/filters')
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['terms', 'faculties', 'course_offerings'],
            ]);

        $this->withToken('demo-admin-token')
            ->getJson('/api/v1/analytics/turn-up-rates')
            ->assertStatus(200)
            ->assertJsonPath('data.strategy', 'turn_up');

        $this->withToken('demo-admin-token')
            ->getJson('/api/v1/analytics/low-attendance')
            ->assertStatus(200)
            ->assertJsonPath('data.strategy', 'low_attendance');

        $this->withToken('demo-admin-token')
            ->getJson('/api/v1/analytics/leave-replacement-trends')
            ->assertStatus(200)
            ->assertJsonPath('data.strategy', 'leave_trends');

        $csvResponse = $this->withToken('demo-admin-token')
            ->get('/api/v1/analytics/export?strategy=low_attendance');

        $csvResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('student_number', $csvContent);
        $this->assertStringContainsString('25WMR09802', $csvContent);
    }

    public function test_analytics_filter_and_policy_validation_returns_422_on_invalid_input(): void
    {
        $this->withToken('demo-admin-token')
            ->getJson('/api/v1/analytics/overview?strategy=invalid_strategy&threshold=150&date_from=2026-10-10&date_to=2026-10-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['strategy', 'threshold', 'date_to']);

        $this->withToken('demo-admin-token')
            ->putJson('/api/v1/analytics/policies', [
                'min_attendance_percentage' => 120,
                'late_warning_threshold' => 0,
                'alert_cooldown_days' => -1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'min_attendance_percentage',
                'late_warning_threshold',
                'alert_cooldown_days',
            ]);
    }

    public function test_faculty_admin_can_upsert_policy_and_trigger_alerts_with_cooldown_and_force(): void
    {
        Mail::fake();

        $term = AcademicTerm::query()->firstOrFail();

        $this->withToken('demo-admin-token')
            ->putJson('/api/v1/analytics/policies', [
                'academic_term_id' => $term->id,
                'min_attendance_percentage' => 82.5,
                'late_warning_threshold' => 2,
                'alert_cooldown_days' => 7,
                'is_active' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.min_attendance_percentage', 82.5)
            ->assertJsonPath('data.alert_cooldown_days', 7);

        // First trigger sends mail via Observer pipeline and records cooldown logs
        $firstRun = $this->withToken('demo-admin-token')
            ->postJson('/api/v1/analytics/low-attendance/notify', [
                'academic_term_id' => $term->id,
            ]);

        $firstRun->assertStatus(201)
            ->assertJsonPath('status', 'ok');

        $this->assertGreaterThan(0, $firstRun->json('data.evaluated_at_risk'));
        $this->assertGreaterThan(0, $firstRun->json('data.notifications_created'));
        $this->assertGreaterThan(0, LowAttendanceAlertLog::query()->count());
        Mail::assertSent(AttendChainAlertMail::class);

        // Second immediate trigger without force skips notifications due to cooldown
        $secondRun = $this->withToken('demo-admin-token')
            ->postJson('/api/v1/analytics/low-attendance/notify', [
                'academic_term_id' => $term->id,
            ]);

        $secondRun->assertStatus(200)
            ->assertJsonPath('data.notifications_created', 0);
        $this->assertGreaterThan(0, $secondRun->json('data.skipped_cooldown'));

        // Forced trigger overrides cooldown
        $forcedRun = $this->withToken('demo-admin-token')
            ->postJson('/api/v1/analytics/low-attendance/notify', [
                'academic_term_id' => $term->id,
                'force' => true,
            ]);

        $forcedRun->assertStatus(201);
        $this->assertGreaterThan(0, $forcedRun->json('data.notifications_created'));
    }
}
