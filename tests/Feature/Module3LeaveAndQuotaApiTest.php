<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management Feature Tests
 * Description: Verifies student leave submission, quota deduction/release, RBAC & BOLA/IDOR
 *              enforcement across students/parents/tutors/admins, Module 2 attendance excusal sync,
 *              and Module 5 notification dispatch.
 */

namespace Tests\Feature;

use App\Mail\AttendChainAlertMail;
use App\Models\AcademicTerm;
use App\Models\CourseOffering;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\AttendChainModule3Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Module3LeaveAndQuotaApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.api_jwt_secret' => str_repeat('b', 64),
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.attendance.enabled' => false,
            'attendchain.integration.internal_api_token' => 'test-internal-token',
            'attendchain.mail.mailer' => 'array',
        ]);
        $this->seed(AttendChainModule3Seeder::class);
        foreach ([
            'admin' => 'admin@tarc.edu.my',
            'parent-lim' => 'parent.lim@tarc.edu.my',
            'parent-tan' => 'parent.tan@tarc.edu.my',
            'tutor-ong' => 'tutor.ong@tarc.edu.my',
            'student-wei' => 'student.wei@tarc.edu.my',
            'student-hui' => 'student.hui@tarc.edu.my',
            'student-tan' => 'student.tan@tarc.edu.my',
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

    public function test_unauthenticated_requests_are_rejected_and_rbac_protects_admin_endpoints(): void
    {
        $this->getJson('/api/leaves')->assertStatus(401);
        $this->getJson('/api/quotas')->assertStatus(401);

        $pendingLeave = LeaveRequest::query()
            ->where('status', LeaveRequest::STATUS_PENDING)
            ->firstOrFail();

        // Student, Parent, and Tutor cannot approve or reject leave applications
        foreach (['student-wei', 'parent-lim', 'tutor-ong'] as $key) {
            $token = $this->tokenFor($key);
            $this->withToken($token)
                ->postJson("/api/leaves/{$pendingLeave->id}/approve")
                ->assertStatus(403);

            $this->withToken($token)
                ->postJson("/api/leaves/{$pendingLeave->id}/reject", [
                    'review_remarks' => 'Unauthorized reject attempt',
                ])
                ->assertStatus(403);

            $this->withToken($token)
                ->putJson('/api/quotas/policies', [
                    'annual_limit' => 20,
                    'medical_limit' => 20,
                    'emergency_limit' => 10,
                ])
                ->assertStatus(403);
        }
    }

    public function test_bola_idor_boundaries_for_students_and_parents_on_leaves_and_quotas(): void
    {
        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $studentTan = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        $tanLeave = LeaveRequest::query()->where('student_id', $studentTan->id)->firstOrFail();
        $weiPendingLeave = LeaveRequest::query()
            ->where('student_id', $studentWei->id)
            ->where('status', LeaveRequest::STATUS_PENDING)
            ->firstOrFail();

        // Student Wei cannot view Student Tan's leave application or quota (403 BOLA)
        $this->withToken($this->tokenFor('student-wei'))
            ->getJson("/api/leaves/{$tanLeave->id}")
            ->assertStatus(403);

        $this->withToken($this->tokenFor('student-wei'))
            ->getJson("/api/quotas/students/{$studentTan->id}")
            ->assertStatus(403);

        // Student Wei cannot submit leave on behalf of Student Tan (403 BOLA)
        $this->withToken($this->tokenFor('student-wei'))
            ->postJson('/api/leaves', [
                'student_id' => $studentTan->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-10',
                'reason' => 'Attempting to spoof another student ID',
            ])
            ->assertStatus(403);

        // Student Tan cannot cancel Student Wei's pending leave request (403 BOLA)
        $this->withToken($this->tokenFor('student-tan'))
            ->postJson("/api/leaves/{$weiPendingLeave->id}/cancel")
            ->assertStatus(403);

        // Parent Lim can view linked child Wei's leave & quota, but gets 403 on unlinked child Tan
        $parentResponse = $this->withToken($this->tokenFor('parent-lim'))
            ->getJson("/api/leaves/student/{$studentWei->id}")
            ->assertStatus(200);
        $this->assertTrue(in_array($parentResponse->json('status'), ['ok', 200], true));

        $this->withToken($this->tokenFor('parent-lim'))
            ->getJson("/api/leaves/student/{$studentTan->id}")
            ->assertStatus(403);

        $this->withToken($this->tokenFor('parent-lim'))
            ->getJson("/api/quotas/students/{$studentTan->id}")
            ->assertStatus(403);
    }

    public function test_student_can_submit_leave_and_admin_can_approve_with_module2_and_module5_integration(): void
    {
        Mail::fake();

        config()->set('attendchain.integration.mode', 'auto');
        config()->set('attendchain.integration.modules.attendance.enabled', true);

        Http::fake([
            '127.0.0.1:8002/api/attendance/excuse-from-leave*' => Http::response([
                'result' => 'reconciled',
                'synced' => true,
                'changed_records' => 2,
            ], 200),
        ]);

        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();
        $offeringIp = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();

        $quotaBefore = LeaveQuota::query()
            ->where('student_id', $studentWei->id)
            ->where('academic_term_id', $term->id)
            ->firstOrFail();
        $usedBefore = (int) $quotaBefore->used_days;
        $pendingBefore = (int) $quotaBefore->pending_days;

        // 1. Student Wei submits a 2-day medical leave with dirty XSS/path-traversal strings
        $storeResponse = $this->withToken($this->tokenFor('student-wei'))
            ->postJson('/api/leaves', [
                'course_offering_id' => $offeringIp->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-08',
                'end_date' => '2026-12-09',
                'reason' => '<script>alert(1)</script>Dengue fever observation at clinic.',
                'attachment_name' => '../../secret/mc_slip.exe',
            ]);

        $storeResponse->assertStatus(201);
        $this->assertTrue(in_array($storeResponse->json('status'), ['ok', 201], true));
        $storeData = $this->extractPayloadData($storeResponse);
        $this->assertSame('pending', $storeData['status']);
        $this->assertSame(2, (int) $storeData['total_days']);

        $leaveId = (int) $storeData['id'];
        $this->assertStringNotContainsString('<script>', (string) $storeData['reason']);
        $this->assertStringNotContainsString('..', (string) $storeData['attachment_name']);
        $this->assertStringEndsWith('.pdf', (string) $storeData['attachment_name']);
        $this->assertNull($storeData['attachment_reference']);

        $quotaAfterSubmit = $quotaBefore->fresh();
        $medicalPoolBefore = $quotaBefore->categoryPoolSummary();
        $this->assertSame($pendingBefore, (int) $quotaAfterSubmit->pending_days);
        $this->assertSame(2, $medicalPoolBefore['medical_pending_days']);

        // 2. Faculty Admin approves the leave application
        $approveResponse = $this->withToken($this->tokenFor('admin'))
            ->postJson("/api/leaves/{$leaveId}/approve", [
                'review_remarks' => 'Medical certificate verified and approved.',
            ]);

        $approveResponse->assertStatus(200);
        $approveData = $this->extractPayloadData($approveResponse);
        $this->assertSame('approved', $approveData['status']);
        $this->assertSame('module2_api', $approveData['metadata']['attendance_sync']['source'] ?? null);
        $this->assertTrue($approveData['metadata']['attendance_sync']['synced'] ?? false);
        $this->assertNotNull($approveData['attendance_synced_at']);

        $quotaAfterApprove = $quotaBefore->fresh();
        $medicalPoolAfterApprove = $quotaAfterApprove->categoryPoolSummary();
        $this->assertSame($pendingBefore, (int) $quotaAfterApprove->pending_days);
        $this->assertSame($usedBefore, (int) $quotaAfterApprove->used_days);
        $this->assertSame(0, $medicalPoolAfterApprove['medical_pending_days']);
        $this->assertSame($medicalPoolBefore['medical_used_days'] + 2, $medicalPoolAfterApprove['medical_used_days']);

        // Verify Module 2 HTTP webhook was called
        Http::assertSent(function ($request) use ($leaveId): bool {
            return str_contains($request->url(), '/api/attendance/excuse-from-leave')
                && $request['leave_request_id'] === $leaveId
                && $request['outcome'] === 'excused';
        });

        // Student, linked parent and the tutor of the affected class receive a decision.
        $decisionNotifications = NotificationRecord::query()
            ->where('leave_request_id', $leaveId)
            ->where('event_type', NotificationRecord::EVENT_LEAVE_DECISION)
            ->get();

        $this->assertGreaterThanOrEqual(3, $decisionNotifications->count());
        $tutorUser = User::where('email', 'tutor.ong@tarc.edu.my')->firstOrFail();
        $tutorNotice = $decisionNotifications->firstWhere('recipient_user_id', $tutorUser->id);
        $this->assertNotNull($tutorNotice);
        $this->assertSame('tutor', $tutorNotice->metadata['audience'] ?? null);
        $this->assertStringNotContainsString('Dengue fever', $tutorNotice->message);
        Mail::assertSent(AttendChainAlertMail::class);

        // 3. Re-approving or cancelling an already-approved leave returns 409 Conflict (State Pattern)
        $this->withToken($this->tokenFor('admin'))
            ->postJson("/api/leaves/{$leaveId}/approve")
            ->assertStatus(409);

        $this->withToken($this->tokenFor('student-wei'))
            ->postJson("/api/leaves/{$leaveId}/cancel")
            ->assertStatus(409);

        // 4. Personal leave deducts from the independent general pool without affecting medical quota
        $personalResponse = $this->withToken($this->tokenFor('student-wei'))
            ->postJson('/api/leaves', [
                'course_offering_id' => $offeringIp->id,
                'leave_type' => 'personal',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-20',
                'reason' => 'Personal family matter requiring 1 day leave.',
            ]);
        $personalResponse->assertStatus(201);
        $personalQuota = $quotaBefore->fresh();
        $this->assertSame($pendingBefore + 1, (int) $personalQuota->pending_days);
        $this->assertSame(
            $medicalPoolAfterApprove['medical_used_days'],
            $personalQuota->categoryPoolSummary()['medical_used_days']
        );
    }

    public function test_deferred_attendance_response_keeps_approved_leave_unsynced(): void
    {
        Mail::fake();
        config()->set('attendchain.integration.mode', 'auto');
        config()->set('attendchain.integration.modules.attendance.enabled', true);
        Http::fake([
            '127.0.0.1:8002/api/attendance/excuse-from-leave*' => Http::response([
                'result' => 'deferred',
                'synced' => false,
                'changed_records' => 0,
            ], 202),
        ]);

        $pendingLeave = LeaveRequest::query()->where('status', LeaveRequest::STATUS_PENDING)->firstOrFail();
        $response = $this->withToken($this->tokenFor('admin'))
            ->postJson("/api/leaves/{$pendingLeave->id}/approve");

        $response->assertOk();
        $data = $this->extractPayloadData($response);
        $this->assertSame('approved', $data['status']);
        $this->assertFalse($data['metadata']['attendance_sync']['synced']);
        $this->assertSame('deferred', $data['metadata']['attendance_sync']['result']);
        $this->assertNull($data['attendance_synced_at']);
        Http::assertSent(fn ($request) => $request['leave_request_id'] === $pendingLeave->id);
    }

    public function test_stale_reviewers_cannot_charge_the_same_general_quota_twice(): void
    {
        Mail::fake();
        $pending = LeaveRequest::query()->where('leave_type', 'academic_event')
            ->where('status', 'pending')->firstOrFail();
        $firstView = LeaveRequest::findOrFail($pending->id);
        $secondView = LeaveRequest::findOrFail($pending->id);
        $quota = LeaveQuota::resolveOrCreateForStudent($pending->student_id, $pending->academic_term_id);
        $usedBefore = $quota->used_days;
        $pendingBefore = $quota->pending_days;
        $admin = User::where('email', 'admin@tarc.edu.my')->firstOrFail();

        app(\App\Services\Leave\LeaveManagementService::class)->approveLeaveRequest($firstView, $admin);
        try {
            app(\App\Services\Leave\LeaveManagementService::class)->approveLeaveRequest($secondView, $admin);
            $this->fail('A stale second approval must be rejected.');
        } catch (\DomainException) {
            // The state is reread under the database lock.
        }

        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertSame($usedBefore + $pending->total_days, $quota->fresh()->used_days);
        $this->assertSame($pendingBefore - $pending->total_days, $quota->fresh()->pending_days);
    }

    public function test_client_supplied_attachment_path_cannot_be_attached_to_a_new_leave(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('leave-attachments/another-student.pdf', 'private');
        $offering = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();

        $this->withToken($this->tokenFor('student-wei'))->postJson('/api/leaves', [
            'course_offering_id' => $offering->id,
            'leave_type' => 'medical',
            'start_date' => '2026-12-19',
            'end_date' => '2026-12-19',
            'reason' => 'Attempting to claim another stored attachment.',
            'attachment_reference' => 'leave-attachments/another-student.pdf',
        ])->assertStatus(422);

        $legacy = LeaveRequest::query()->where('student_id',
            Student::where('student_number', '25WMR09801')->firstOrFail()->id)
            ->where('status', 'pending')->firstOrFail();
        $legacy->forceFill(['attachment_reference' => 'leave-attachments/another-student.pdf'])->save();
        $show = $this->withToken($this->tokenFor('student-wei'))
            ->getJson("/api/leaves/{$legacy->id}")->assertOk();
        $this->assertNull($this->extractPayloadData($show)['attachment_url']);
        $this->withToken($this->tokenFor('student-wei'))
            ->getJson("/api/leaves/{$legacy->id}/attachment")->assertNotFound();
    }

    public function test_reject_and_cancel_release_reserved_pending_quota_days_and_admin_can_upsert_quota_policy(): void
    {
        Mail::fake();

        $studentHui = Student::query()->where('student_number', '25WMR09802')->firstOrFail();
        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();

        $pendingHuiLeave = LeaveRequest::query()
            ->where('student_id', $studentHui->id)
            ->where('status', LeaveRequest::STATUS_PENDING)
            ->firstOrFail();

        $quotaBefore = LeaveQuota::query()
            ->where('student_id', $studentHui->id)
            ->where('academic_term_id', $term->id)
            ->firstOrFail();
        $this->assertSame(1, (int) $quotaBefore->pending_days);

        // Reject releases pending_days back to 0
        $rejectResponse = $this->withToken($this->tokenFor('admin'))
            ->postJson("/api/leaves/{$pendingHuiLeave->id}/reject", [
                'review_remarks' => 'Please attach official endorsement letter from event advisor.',
            ]);

        $rejectResponse->assertStatus(200);
        $rejectData = $this->extractPayloadData($rejectResponse);
        $this->assertSame('rejected', $rejectData['status']);

        $this->assertSame(0, (int) $quotaBefore->fresh()->pending_days);

        // Faculty Admin upserts quota policy for Student Hui
        $policyResponse = $this->withToken($this->tokenFor('admin'))
            ->putJson('/api/quotas/policies', [
                'student_id' => $studentHui->id,
                'academic_term_id' => $term->id,
                'annual_limit' => 12,
                'medical_limit' => 16,
                'emergency_limit' => 6,
                'carry_forward_days' => 2,
                'is_active' => true,
                'remarks' => 'Extended allowance for university representative athlete',
            ]);

        $policyResponse->assertStatus(200);
        $policyData = $this->extractPayloadData($policyResponse);
        $this->assertSame(14, (int) ($policyData['effective_total_limit'] ?? 0));
        $this->assertSame(14, (int) ($policyData['remaining_days'] ?? 0));

        // Omitting academic_term_id for default policy resolves to latest active term consistently
        $this->withToken($this->tokenFor('admin'))
            ->putJson('/api/quotas/policies', [
                'student_id' => null,
                'annual_limit' => 13,
                'medical_limit' => 15,
                'emergency_limit' => 6,
                'carry_forward_days' => 1,
                'is_active' => true,
            ])
            ->assertStatus(200);

        $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/quotas')
            ->assertStatus(200)
            ->assertJsonPath('data.effective_default_policy.annual_limit', 13)
            ->assertJsonPath('data.effective_default_policy.medical_limit', 15);
    }

    public function test_dev_login_jwt_can_fetch_leave_options_and_quotas(): void
    {
        $loginResponse = $this->postJson('/api/auth/dev-login', [
            'email' => 'student.wei@tarc.edu.my',
        ])->assertStatus(200);

        $jwt = (string) ($loginResponse->json('data.access_token') ?? $loginResponse->json('access_token'));
        $this->assertNotSame('', $jwt);

        $optionsResponse = $this->withToken($jwt)
            ->getJson('/api/leaves/options')
            ->assertStatus(200);

        $optionsData = $this->extractPayloadData($optionsResponse);
        $this->assertSame('25WMR09801', $optionsData['student']['student_number'] ?? null);
        $this->assertNotEmpty($optionsData['leave_types'] ?? []);
        $this->assertNotEmpty($optionsData['course_offerings'] ?? []);

        $this->withToken($jwt)
            ->getJson('/api/quotas')
            ->assertStatus(200);
    }

    public function test_student_can_upload_supporting_attachment_and_bola_protects_download(): void
    {
        Storage::fake('local');

        $offeringIp = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();

        // 1. Disallowed executable upload is rejected with 422
        $badFile = UploadedFile::fake()->create('exploit.php', 10, 'application/x-php');
        $this->withToken($this->tokenFor('student-wei'))
            ->post('/api/leaves', [
                'course_offering_id' => $offeringIp->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-15',
                'end_date' => '2026-12-15',
                'reason' => 'Attempting disallowed file extension upload',
                'attachment' => $badFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 2. Valid JPG medical slip upload is persisted privately on disk 'local'
        $validSlip = UploadedFile::fake()->create('mc_clinic_photo.jpg', 120, 'image/jpeg');
        $uploadResponse = $this->withToken($this->tokenFor('student-wei'))
            ->post('/api/leaves', [
                'course_offering_id' => $offeringIp->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-16',
                'end_date' => '2026-12-16',
                'reason' => 'Clinic consultation with uploaded MC photo.',
                'attachment' => $validSlip,
            ], ['Accept' => 'application/json']);

        $uploadResponse->assertStatus(201);
        $data = $this->extractPayloadData($uploadResponse);
        $leaveId = (int) $data['id'];

        $this->assertTrue((bool) ($data['has_attachment_file'] ?? false));
        $this->assertSame('mc_clinic_photo.jpg', $data['attachment_name'] ?? null);
        $this->assertStringStartsWith('leave-attachments/', (string) ($data['attachment_reference'] ?? ''));
        Storage::disk('local')->assertExists((string) $data['attachment_reference']);

        // 3. Owner student and Faculty Admin can download/preview; another student is blocked (403 BOLA)
        $this->withToken($this->tokenFor('student-wei'))
            ->get("/api/leaves/{$leaveId}/attachment")
            ->assertStatus(200);

        $this->withToken($this->tokenFor('admin'))
            ->get("/api/leaves/{$leaveId}/attachment")
            ->assertStatus(200);

        $this->withToken($this->tokenFor('student-tan'))
            ->get("/api/leaves/{$leaveId}/attachment", ['Accept' => 'application/json'])
            ->assertStatus(403);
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
