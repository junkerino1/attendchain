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
use App\Models\ClassSessionRequest;
use App\Models\ClassSession;
use App\Models\NotificationRecord;
use App\Models\Tutor;
use App\Models\User;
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
        config([
            'services.api_jwt_secret' => str_repeat('b', 64),
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.leave.enabled' => false,
            'attendchain.integration.demo_fixtures' => false,
            'attendchain.mail.mailer' => 'array',
        ]);
        $this->seed(AttendChainModule3Seeder::class);
        foreach ([
            'admin' => 'admin@tarc.edu.my',
            'tutor-ong' => 'tutor.ong@tarc.edu.my',
            'tutor-lim' => 'tutor.lim@tarc.edu.my',
            'student-wei' => 'student.wei@tarc.edu.my',
        ] as $key => $email) {
            User::where('email', $email)->firstOrFail()->forceFill([
                'api_token_hash' => hash('sha256', hash('sha256', 'test-'.$key)),
            ])->save();
        }
    }

    private function tokenFor(string $key): string
    {
        return hash('sha256', 'test-'.$key);
    }

    public function test_rbac_and_tutor_ownership_bola_on_class_replacement_requests(): void
    {
        $tutorOng = Tutor::query()->where('staff_number', 'STF-1042')->firstOrFail();
        $venue = Venue::query()->where('code', 'DK-B204')->firstOrFail();

        $ongSession = ClassSession::query()
            ->whereDoesntHave('classReplacementRequests')
            ->whereHas('timetableSlot.class', fn ($q) => $q->where('tutor_id', $tutorOng->id))
            ->firstOrFail();

        // Student and Parent cannot submit replacement requests (403)
        $this->withToken($this->tokenFor('student-wei'))
            ->postJson('/api/replacements', [
                'class_session_id' => $ongSession->id,
                'proposed_date' => '2026-12-12',
                'proposed_start_time' => '10:00',
                'proposed_end_time' => '12:00',
                'reason' => 'Student trying to reschedule class',
            ])
            ->assertStatus(403);

        // Tutor Lim (STF-1088) cannot submit a replacement request for Tutor Ong's class session (403 BOLA)
        $this->withToken($this->tokenFor('tutor-lim'))
            ->postJson('/api/replacements', [
                'class_session_id' => $ongSession->id,
                'proposed_venue_id' => $venue->id,
                'proposed_date' => '2026-12-12',
                'proposed_start_time' => '10:00',
                'proposed_end_time' => '12:00',
                'reason' => 'Another tutor attempting to reschedule Tutor Ong session',
            ])
            ->assertStatus(403);

        $ongPendingRep = ClassReplacementRequest::query()
            ->where('tutor_id', $tutorOng->id)
            ->where('status', ClassReplacementRequest::STATUS_PENDING)
            ->firstOrFail();

        // Tutor Lim cannot view or cancel Tutor Ong's replacement request (403 BOLA)
        $this->withToken($this->tokenFor('tutor-lim'))
            ->getJson("/api/replacements/{$ongPendingRep->id}")
            ->assertStatus(403);

        $this->withToken($this->tokenFor('tutor-lim'))
            ->postJson("/api/replacements/{$ongPendingRep->id}/cancel")
            ->assertStatus(403);

        // Tutor Ong cannot approve his own replacement request (403 RBAC - Faculty Admin only)
        $this->withToken($this->tokenFor('tutor-ong'))
            ->postJson("/api/replacements/{$ongPendingRep->id}/approve")
            ->assertStatus(403);
    }

    public function test_tutor_submits_replacement_and_admin_approves_provisioning_replacement_session_and_notification(): void
    {
        Mail::fake();

        $tutorOng = Tutor::query()->where('staff_number', 'STF-1042')->firstOrFail();
        $venue = Venue::query()->where('code', 'DK-B204')->firstOrFail();

        $targetSession = ClassSession::query()
            ->whereDoesntHave('classReplacementRequests')
            ->whereHas('timetableSlot.class', fn ($q) => $q->where('tutor_id', $tutorOng->id))
            ->firstOrFail();

        // 1. Mismatched replacement duration (3 hours for a 2-hour class) is rejected with 422
        $this->withToken($this->tokenFor('tutor-ong'))
            ->postJson('/api/replacements', [
                'class_session_id' => $targetSession->id,
                'proposed_venue_id' => $venue->id,
                'proposed_date' => '2026-12-12',
                'proposed_start_time' => '09:00',
                'proposed_end_time' => '12:00',
                'reason' => 'Testing mismatched replacement duration validation.',
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['proposed_end_time']]]);

        // 2. Tutor Ong submits a valid Saturday morning replacement request
        $storeResponse = $this->withToken($this->tokenFor('tutor-ong'))
            ->postJson('/api/replacements', [
                'class_session_id' => $targetSession->id,
                'proposed_venue_id' => $venue->id,
                'proposed_date' => '2026-12-12', // Saturday
                'proposed_start_time' => '09:00',
                'proposed_end_time' => '11:00',
                'reason' => 'Rescheduling practical due to external industry accreditation panel meeting.',
            ]);

        $storeResponse->assertStatus(201);
        $this->assertTrue(in_array($storeResponse->json('status'), ['ok', 201], true));
        $storeData = $this->extractPayloadData($storeResponse);
        $this->assertSame('pending', $storeData['status']);
        $this->assertFalse((bool) $storeData['has_venue_conflict']);
        $this->assertFalse((bool) $storeData['has_tutor_conflict']);

        $replacementId = (int) $storeData['id'];

        // 2. Faculty Admin approves the replacement request
        $approveResponse = $this->withToken($this->tokenFor('admin'))
            ->postJson("/api/replacements/{$replacementId}/approve", [
                'review_remarks' => 'Approved Saturday 09:00-11:00 replacement session in DK-B204.',
            ]);

        $approveResponse->assertStatus(200);
        $approveData = $this->extractPayloadData($approveResponse);
        $this->assertSame('approved', $approveData['status']);

        $replacementSessionId = $approveData['replacement_session_id'];
        $this->assertNotNull($replacementSessionId);
        $this->assertDatabaseHas('class_sessions', [
            'id' => $replacementSessionId,
            'venue_id' => $venue->id,
            'replacement_for_session_id' => $targetSession->id,
            'status' => 'replacement',
        ]);

        // Verify Module 5 notification dispatched to Tutor Ong
        $this->assertDatabaseHas('notifications', [
            'class_replacement_request_id' => $replacementId,
            'event_type' => NotificationRecord::EVENT_REPLACEMENT_DECISION,
            'recipient_user_id' => $tutorOng->user_id,
        ]);

        $enrolledStudents = $targetSession->timetableSlot->class->academicGroups()
            ->with('students.user')->get()
            ->flatMap(fn ($group) => $group->students)->unique('id');
        $this->assertNotEmpty($enrolledStudents);
        foreach ($enrolledStudents as $student) {
            $this->assertDatabaseHas('notifications', [
                'class_replacement_request_id' => $replacementId,
                'event_type' => NotificationRecord::EVENT_REPLACEMENT_DECISION,
                'recipient_user_id' => $student->user_id,
                'student_id' => $student->id,
            ]);
        }

        Mail::assertSent(AttendChainAlertMail::class);

        // 3. Re-approving or rejecting an already-approved replacement returns 409 Conflict
        $this->withToken($this->tokenFor('admin'))
            ->postJson("/api/replacements/{$replacementId}/reject", [
                'review_remarks' => 'Attempting to reject after approval',
            ])
            ->assertStatus(409);
    }

    public function test_module3_analytics_trends_endpoint_and_module4_gateway_integration(): void
    {
        $response = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/leaves/analytics-trends')
            ->assertStatus(200);

        $responseData = $response->json();
        $trendsData = isset($responseData['data']['leave_summary'])
            ? $responseData['data']
            : (isset($responseData['leave_summary']) ? $responseData : $this->extractPayloadData($response));

        $this->assertSame('eloquent_module3', $trendsData['source'] ?? $response->json('source'));
        $this->assertArrayHasKey('leave_summary', $trendsData);
        $this->assertArrayHasKey('replacement_summary', $trendsData);

        $this->assertGreaterThanOrEqual(4, (int) $trendsData['leave_summary']['total']);
        $this->assertGreaterThanOrEqual(2, (int) $trendsData['replacement_summary']['total']);

        // Verify Module 4 Analytics endpoint now automatically reflects live Module 3 Eloquent data
        $module4Response = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/analytics/leave-replacement-trends')
            ->assertStatus(200);

        $module4Data = $this->extractPayloadData($module4Response);
        $this->assertSame('eloquent_module3', $module4Data['data_sources']['leave_module'] ?? $module4Response->json('data.data_sources.leave_module'));

        $this->assertSame(
            (int) $trendsData['leave_summary']['total'],
            (int) ($module4Data['summary']['leave']['total'] ?? $module4Response->json('data.summary.leave.total'))
        );
    }

    public function test_module3_trends_include_the_timetable_replacement_request_source(): void
    {
        $before = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/leaves/analytics-trends')->assertOk();
        $beforeData = $this->extractPayloadData($before);
        $session = ClassSession::query()->where('status', 'scheduled')->firstOrFail();
        $class = $session->timetableSlot->class;
        $tutorUserId = $class->tutor->user_id;

        ClassSessionRequest::query()->create([
            'class_session_id' => $session->id,
            'type' => 'replacement',
            'status' => 'approved',
            'requested_by' => $tutorUserId,
            'reason' => 'Timetable replacement included in Module 3 analytics.',
            'venue_id' => $session->venue_id ?? $session->timetableSlot->venue_id,
            'starts_at' => '2026-12-18 09:00:00',
            'ends_at' => '2026-12-18 11:00:00',
        ]);

        $after = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/leaves/analytics-trends?course_offering_id='.$class->course_offering_id)
            ->assertOk();
        $all = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/leaves/analytics-trends')->assertOk();
        $afterData = $this->extractPayloadData($after);
        $allData = $this->extractPayloadData($all);

        $this->assertSame(
            $beforeData['replacement_summary']['total'] + 1,
            $allData['replacement_summary']['total'],
        );
        $this->assertGreaterThanOrEqual(1, $afterData['replacement_summary']['approved']);
        $this->assertGreaterThanOrEqual(1, $afterData['by_course'][0]['replacement_approved']);

        $module4 = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/analytics/leave-replacement-trends?course_offering_id='.$class->course_offering_id)
            ->assertOk();
        $module4Data = $this->extractPayloadData($module4);
        $this->assertSame(
            $afterData['replacement_summary']['total'],
            $module4Data['summary']['replacement']['total'],
        );
    }

    public function test_dev_login_jwt_tutor_can_fetch_replacement_options_and_cancel_own_request(): void
    {
        $loginResponse = $this->postJson('/api/auth/dev-login', [
            'email' => 'tutor.ong@tarc.edu.my',
        ])->assertStatus(200);

        $jwt = (string) ($loginResponse->json('data.access_token') ?? $loginResponse->json('access_token'));
        $this->assertNotSame('', $jwt);

        $optionsResponse = $this->withToken($jwt)
            ->getJson('/api/replacements/options')
            ->assertStatus(200);

        $optionsData = $this->extractPayloadData($optionsResponse);
        $this->assertNotEmpty($optionsData['sessions'] ?? []);
        $this->assertNotEmpty($optionsData['venues'] ?? []);

        $pendingRep = ClassReplacementRequest::query()
            ->where('status', ClassReplacementRequest::STATUS_PENDING)
            ->firstOrFail();

        $cancelResponse = $this->withToken($jwt)
            ->postJson("/api/replacements/{$pendingRep->id}/cancel", [
                'review_remarks' => 'Withdrawn via tutor portal.',
            ])
            ->assertStatus(200);

        $cancelData = $this->extractPayloadData($cancelResponse);
        $this->assertSame('cancelled', $cancelData['status']);
    }

    private function extractPayloadData($response): array
    {
        $payload = $response->json();
        if (isset($payload['data']) && is_array($payload['data']) && isset($payload['data']['data'])) {
            return $payload['data']['data'];
        }

        return (array) ($payload['data'] ?? $payload);
    }
}
