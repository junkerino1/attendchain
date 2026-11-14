<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management Feature Tests
 * Description: Verifies tutor class-replacement request submission, tutor ownership BOLA checks,
 *              operating hours & conflict detection, Faculty Admin approval provisioning
 *              replacement ClassSessions, and Module 4 analytics trends integration.
 */

namespace Tests\Feature;

use App\Mail\AttendChainAlertMail;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\NotificationRecord;
use App\Models\Teacher;
use App\Models\Venue;
use Database\Seeders\AttendChainModule3Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Module3ClassReplacementApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AttendChainModule3Seeder::class);
    }

    public function test_rbac_and_tutor_ownership_bola_on_class_replacement_requests(): void
    {
        $teacherOng = Teacher::query()->where('staff_number', 'STF-1042')->firstOrFail();
        $venue = Venue::query()->where('code', 'DK-B204')->firstOrFail();

        $ongSession = ClassSession::query()
            ->whereDoesntHave('classReplacementRequests')
            ->whereHas('timetableSlot.class', fn ($q) => $q->where('teacher_id', $teacherOng->id))
            ->firstOrFail();

        // Student and Parent cannot submit replacement requests (403)
        $this->withToken('demo-student-wei-token')
            ->postJson('/api/v1/replacements', [
                'class_session_id' => $ongSession->id,
                'proposed_date' => '2026-12-12',
                'proposed_start_time' => '10:00',
                'proposed_end_time' => '12:00',
                'reason' => 'Student trying to reschedule class',
            ])
            ->assertStatus(403);

        // Tutor Lim (STF-1088) cannot submit a replacement request for Tutor Ong's class session (403 BOLA)
        $this->withToken('demo-tutor-lim-token')
            ->postJson('/api/v1/replacements', [
                'class_session_id' => $ongSession->id,
                'proposed_venue_id' => $venue->id,
                'proposed_date' => '2026-12-12',
                'proposed_start_time' => '10:00',
                'proposed_end_time' => '12:00',
                'reason' => 'Another tutor attempting to reschedule Tutor Ong session',
            ])
            ->assertStatus(403);

        $ongPendingRep = ClassReplacementRequest::query()
            ->where('teacher_id', $teacherOng->id)
            ->where('status', ClassReplacementRequest::STATUS_PENDING)
            ->firstOrFail();

        // Tutor Lim cannot view or cancel Tutor Ong's replacement request (403 BOLA)
        $this->withToken('demo-tutor-lim-token')
            ->getJson("/api/v1/replacements/{$ongPendingRep->id}")
            ->assertStatus(403);

        $this->withToken('demo-tutor-lim-token')
            ->postJson("/api/v1/replacements/{$ongPendingRep->id}/cancel")
            ->assertStatus(403);

        // Tutor Ong cannot approve his own replacement request (403 RBAC - Faculty Admin only)
        $this->withToken('demo-tutor-ong-token')
            ->postJson("/api/v1/replacements/{$ongPendingRep->id}/approve")
            ->assertStatus(403);
    }

    public function test_tutor_submits_replacement_and_admin_approves_provisioning_replacement_session_and_notification(): void
    {
        Mail::fake();

        $teacherOng = Teacher::query()->where('staff_number', 'STF-1042')->firstOrFail();
        $venue = Venue::query()->where('code', 'DK-B204')->firstOrFail();

        $targetSession = ClassSession::query()
            ->whereDoesntHave('classReplacementRequests')
            ->whereHas('timetableSlot.class', fn ($q) => $q->where('teacher_id', $teacherOng->id))
            ->firstOrFail();

        // 1. Tutor Ong submits a valid Saturday morning replacement request
        $storeResponse = $this->withToken('demo-tutor-ong-token')
            ->postJson('/api/v1/replacements', [
                'class_session_id' => $targetSession->id,
                'proposed_venue_id' => $venue->id,
                'proposed_date' => '2026-12-12', // Saturday
                'proposed_start_time' => '09:00',
                'proposed_end_time' => '11:00',
                'reason' => 'Rescheduling practical due to external industry accreditation panel meeting.',
            ]);

        $storeResponse->assertStatus(201)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.has_venue_conflict', false)
            ->assertJsonPath('data.has_tutor_conflict', false);

        $replacementId = (int) $storeResponse->json('data.id');

        // 2. Faculty Admin approves the replacement request
        $approveResponse = $this->withToken('demo-admin-token')
            ->postJson("/api/v1/replacements/{$replacementId}/approve", [
                'review_remarks' => 'Approved Saturday 09:00-11:00 replacement session in DK-B204.',
            ]);

        $approveResponse->assertStatus(200)
            ->assertJsonPath('data.status', 'approved');

        $replacementSessionId = $approveResponse->json('data.replacement_session_id');
        $this->assertNotNull($replacementSessionId);
        $this->assertDatabaseHas('class_sessions', [
            'id' => $replacementSessionId,
            'status' => 'scheduled',
        ]);

        // Verify Module 5 notification dispatched to Tutor Ong
        $this->assertDatabaseHas('notifications', [
            'class_replacement_request_id' => $replacementId,
            'event_type' => NotificationRecord::EVENT_REPLACEMENT_DECISION,
            'recipient_user_id' => $teacherOng->user_id,
        ]);

        Mail::assertSent(AttendChainAlertMail::class);

        // 3. Re-approving or rejecting an already-approved replacement returns 409 Conflict
        $this->withToken('demo-admin-token')
            ->postJson("/api/v1/replacements/{$replacementId}/reject", [
                'review_remarks' => 'Attempting to reject after approval',
            ])
            ->assertStatus(409);
    }

    public function test_module3_analytics_trends_endpoint_and_module4_gateway_integration(): void
    {
        $response = $this->withToken('demo-admin-token')
            ->getJson('/api/v1/leaves/analytics-trends')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'eloquent_module3')
            ->assertJsonStructure([
                'status',
                'source',
                'leave_summary' => [
                    'total',
                    'approved',
                    'rejected',
                    'pending',
                    'approval_rate',
                    'avg_quota_utilization_pct',
                ],
                'replacement_summary' => [
                    'total',
                    'approved',
                    'pending',
                    'approval_rate',
                ],
                'monthly_trends',
                'by_course',
            ]);

        $this->assertGreaterThanOrEqual(4, (int) $response->json('leave_summary.total'));
        $this->assertGreaterThanOrEqual(2, (int) $response->json('replacement_summary.total'));

        // Verify Module 4 Analytics endpoint now automatically reflects live Module 3 Eloquent data
        $module4Response = $this->withToken('demo-admin-token')
            ->getJson('/api/v1/analytics/leave-replacement-trends')
            ->assertStatus(200)
            ->assertJsonPath('data.data_sources.leave_module', 'eloquent_module3');

        $this->assertSame(
            $response->json('leave_summary.total'),
            $module4Response->json('data.summary.leave.total')
        );
    }
}
