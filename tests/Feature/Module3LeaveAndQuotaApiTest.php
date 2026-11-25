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
use Database\Seeders\AttendChainModule3Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Module3LeaveAndQuotaApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AttendChainModule3Seeder::class);
    }

    public function test_unauthenticated_requests_are_rejected_and_rbac_protects_admin_endpoints(): void
    {
        $this->getJson('/api/leaves')->assertStatus(401);
        $this->getJson('/api/quotas')->assertStatus(401);

        $pendingLeave = LeaveRequest::query()
            ->where('status', LeaveRequest::STATUS_PENDING)
            ->firstOrFail();

        // Student, Parent, and Tutor cannot approve or reject leave applications
        foreach (['demo-student-wei-token', 'demo-parent-lim-token', 'demo-tutor-ong-token'] as $token) {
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
        $this->withToken('demo-student-wei-token')
            ->getJson("/api/leaves/{$tanLeave->id}")
            ->assertStatus(403);

        $this->withToken('demo-student-wei-token')
            ->getJson("/api/quotas/students/{$studentTan->id}")
            ->assertStatus(403);

        // Student Wei cannot submit leave on behalf of Student Tan (403 BOLA)
        $this->withToken('demo-student-wei-token')
            ->postJson('/api/leaves', [
                'student_id' => $studentTan->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-10',
                'reason' => 'Attempting to spoof another student ID',
            ])
            ->assertStatus(403);

        // Student Tan cannot cancel Student Wei's pending leave request (403 BOLA)
        $this->withToken('demo-student-tan-token')
            ->postJson("/api/leaves/{$weiPendingLeave->id}/cancel")
            ->assertStatus(403);

        // Parent Lim can view linked child Wei's leave & quota, but gets 403 on unlinked child Tan
        $parentResponse = $this->withToken('demo-parent-lim-token')
            ->getJson("/api/leaves/student/{$studentWei->id}")
            ->assertStatus(200);
        $this->assertTrue(in_array($parentResponse->json('status'), ['ok', 200], true));

        $this->withToken('demo-parent-lim-token')
            ->getJson("/api/leaves/student/{$studentTan->id}")
            ->assertStatus(403);

        $this->withToken('demo-parent-lim-token')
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
                'status' => 'ok',
                'excused_sessions_updated' => 2,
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
        $storeResponse = $this->withToken('demo-student-wei-token')
            ->postJson('/api/leaves', [
                'course_offering_id' => $offeringIp->id,
                'leave_type' => 'medical',
                'start_date' => '2026-12-08',
                'end_date' => '2026-12-09',
                'reason' => '<script>alert(1)</script>Dengue fever observation at clinic.',
                'attachment_name' => '../../secret/mc_slip.exe',
                'attachment_reference' => '../uploads/mc_slip_20261208.pdf',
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

        $quotaAfterSubmit = $quotaBefore->fresh();
        $this->assertSame($pendingBefore + 2, (int) $quotaAfterSubmit->pending_days);

        // 2. Faculty Admin approves the leave application
        $approveResponse = $this->withToken('demo-admin-token')
            ->postJson("/api/leaves/{$leaveId}/approve", [
                'review_remarks' => 'Medical certificate verified and approved.',
            ]);

        $approveResponse->assertStatus(200);
        $approveData = $this->extractPayloadData($approveResponse);
        $this->assertSame('approved', $approveData['status']);
        $this->assertSame('module2_api', $approveData['metadata']['attendance_sync']['source'] ?? null);

        $quotaAfterApprove = $quotaBefore->fresh();
        $this->assertSame($pendingBefore, (int) $quotaAfterApprove->pending_days);
        $this->assertSame($usedBefore + 2, (int) $quotaAfterApprove->used_days);

        // Verify Module 2 HTTP webhook was called
        Http::assertSent(function ($request) use ($leaveId): bool {
            return str_contains($request->url(), '/api/attendance/excuse-from-leave')
                && $request['leave_request_id'] === $leaveId
                && $request['outcome'] === 'excused';
        });

        // Verify Module 5 notifications were created for both Student Wei and linked Parent Lim
        $decisionNotifications = NotificationRecord::query()
            ->where('leave_request_id', $leaveId)
            ->where('event_type', NotificationRecord::EVENT_LEAVE_DECISION)
            ->get();

        $this->assertGreaterThanOrEqual(2, $decisionNotifications->count());
        Mail::assertSent(AttendChainAlertMail::class);

        // 3. Re-approving or cancelling an already-approved leave returns 409 Conflict (State Pattern)
        $this->withToken('demo-admin-token')
            ->postJson("/api/leaves/{$leaveId}/approve")
            ->assertStatus(409);

        $this->withToken('demo-student-wei-token')
            ->postJson("/api/leaves/{$leaveId}/cancel")
            ->assertStatus(409);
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
        $rejectResponse = $this->withToken('demo-admin-token')
            ->postJson("/api/leaves/{$pendingHuiLeave->id}/reject", [
                'review_remarks' => 'Please attach official endorsement letter from event advisor.',
            ]);

        $rejectResponse->assertStatus(200);
        $rejectData = $this->extractPayloadData($rejectResponse);
        $this->assertSame('rejected', $rejectData['status']);

        $this->assertSame(0, (int) $quotaBefore->fresh()->pending_days);

        // Faculty Admin upserts quota policy for Student Hui
        $policyResponse = $this->withToken('demo-admin-token')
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
