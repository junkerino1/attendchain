<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking Feature Tests
 * Description: Verifies standard API envelope conformance, /api/users/me profiles, admin user
 *              listing & Factory Method role provisioning with Module 1 catalog HTTP consumption,
 *              BOLA & mass-assignment protection, status governance, login auditing with Module 5
 *              & Module 6 integration, inter-module lookup endpoints, SHA-256 single-use parent-student
 *              invitation lifecycle & revocation, and rate limiting.
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Admin;
use App\Models\Cohort;
use App\Models\Faculty;
use App\Models\Log;
use App\Models\NotificationRecord;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\Tutor;
use App\Models\User;
use Database\Seeders\AttendChainModule6And7Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class Module7UserAndParentLinkApiTest extends TestCase
{
    use RefreshDatabase;

    private string $tempLedgerPath;

    private string $internalToken = 'test-internal-service-token';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->tempLedgerPath = sys_get_temp_dir().'/attendchain_m7_ledger_'.uniqid('', true).'.json';

        config([
            'services.api_jwt_secret' => str_repeat('u', 64),
            'attendchain.integration.internal_api_token' => $this->internalToken,
            'attendchain.mail.mailer' => 'array',
            'audit_user.blockchain.driver' => 'embedded',
            'audit_user.blockchain.embedded_ledger_path' => $this->tempLedgerPath,
            'audit_user.ai.driver' => 'rule_based',
            'audit_user.security.hmac_secret' => '',
            'audit_user.security.parent_invite_ttl_minutes' => 60,
            'audit_user.integration.notification_http_enabled' => false,
            'audit_user.integration.notification_base_url' => 'http://127.0.0.1:8000',
            'audit_user.integration.catalog_http_enabled' => false,
            'audit_user.integration.catalog_base_url' => 'http://127.0.0.1:8001',
            'audit_user.integration.catalog_bearer_token' => '',
            'audit_user.integration.allowed_hosts' => ['127.0.0.1', 'localhost'],
            'audit_user.rate_limits.user_read' => 60,
            'audit_user.rate_limits.user_write' => 15,
            'audit_user.rate_limits.parent_invite' => 10,
        ]);

        $this->seed(AttendChainModule6And7Seeder::class);

        $focs = Faculty::query()->where('code', 'FOCS')->firstOrFail();
        $tutorUser = User::query()->where('email', 'tutor.ong@tarc.edu.my')->firstOrFail();
        Tutor::query()->firstOrCreate(
            ['user_id' => $tutorUser->id],
            [
                'faculty_id' => $focs->id,
                'staff_number' => 'STF-1042',
            ]
        );

        foreach ([
            'admin' => 'admin@tarc.edu.my',
            'tutor-ong' => 'tutor.ong@tarc.edu.my',
            'parent-lim' => 'parent.lim@tarc.edu.my',
            'parent-tan' => 'parent.tan@tarc.edu.my',
            'student-wei' => 'student.wei@tarc.edu.my',
            'student-hui' => 'student.hui@tarc.edu.my',
            'student-tan' => 'student.tan@tarc.edu.my',
        ] as $key => $email) {
            User::query()->where('email', $email)->firstOrFail()->forceFill([
                'api_token_hash' => hash('sha256', $this->tokenFor($key)),
            ])->save();
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->tempLedgerPath) && is_file($this->tempLedgerPath)) {
            @unlink($this->tempLedgerPath);
        }

        parent::tearDown();
    }

    private function tokenFor(string $key): string
    {
        return hash('sha256', 'm7-test-'.$key);
    }

    private function assertStandardApiEnvelope(TestResponse $response, int $expectedStatus): void
    {
        $response->assertStatus($expectedStatus);
        $response->assertHeader('X-Request-Id');
        $this->assertNotSame('', trim((string) $response->headers->get('X-Request-Id')));

        $json = $response->json();
        $this->assertIsArray($json);
        $this->assertSame(
            ['status', 'title', 'desc', 'ip_addr', 'timestamp', 'data'],
            array_keys($json)
        );
        $this->assertSame($expectedStatus, $json['status']);
        $this->assertIsString($json['title']);
        $this->assertNotSame('', $json['title']);
        $this->assertIsString($json['desc']);
        $this->assertIsString($json['ip_addr']);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            (string) $json['timestamp']
        );
    }

    public function test_users_me_returns_authenticated_profile_and_role_specific_relationships(): void
    {
        $unauth = $this->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($unauth, 401);

        // Student profile
        $studentResp = $this->withToken($this->tokenFor('student-wei'))->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($studentResp, 200);
        $this->assertSame('student', $studentResp->json('data.role'));
        $this->assertSame('25WMR09801', $studentResp->json('data.student_profile.student_number'));

        // Tutor profile
        $tutorResp = $this->withToken($this->tokenFor('tutor-ong'))->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($tutorResp, 200);
        $this->assertSame('tutor', $tutorResp->json('data.role'));
        $this->assertSame('STF-1042', $tutorResp->json('data.tutor_profile.staff_number'));
        $this->assertSame('FOCS', $tutorResp->json('data.tutor_profile.faculty_code'));

        // Admin profile
        $adminResp = $this->withToken($this->tokenFor('admin'))->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($adminResp, 200);
        $this->assertSame('faculty_admin', $adminResp->json('data.role'));
        $this->assertSame('ADM-0001', $adminResp->json('data.admin_profile.staff_number'));

        // Parent profile with linked children
        $parentResp = $this->withToken($this->tokenFor('parent-lim'))->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($parentResp, 200);
        $this->assertSame('parent', $parentResp->json('data.role'));
        $linkedNumbers = array_column((array) $parentResp->json('data.linked_children'), 'student_number');
        $this->assertContains('25WMR09801', $linkedNumbers);
        $this->assertContains('25WMR09802', $linkedNumbers);
    }

    public function test_admin_lists_filters_and_provisions_all_roles_while_non_admins_receive_403(): void
    {
        $faculty = Faculty::query()->where('code', 'FOCS')->firstOrFail();
        $cohort = Cohort::query()->where('intake_code', '202506')->firstOrFail();
        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();

        // Non-admin roles receive 403
        foreach (['student-wei', 'tutor-ong', 'parent-lim'] as $actorKey) {
            $listDenied = $this->withToken($this->tokenFor($actorKey))->getJson('/api/users');
            $this->assertStandardApiEnvelope($listDenied, 403);

            $createDenied = $this->withToken($this->tokenFor($actorKey))->postJson('/api/users', [
                'name' => 'Unauthorized Account',
                'email' => 'unauth.'.$actorKey.'@tarc.edu.my',
                'role' => 'parent',
            ]);
            $this->assertStandardApiEnvelope($createDenied, 403);
        }

        // Faculty Admin lists and filters users
        $listResp = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/users?role=student&search=Lim');
        $this->assertStandardApiEnvelope($listResp, 200);
        $this->assertGreaterThanOrEqual(2, count((array) $listResp->json('data.users')));
        foreach ($listResp->json('data.users') as $userRow) {
            $this->assertSame('student', $userRow['role']);
        }

        // 1. Provision Student
        $studentResp = $this->withToken($this->tokenFor('admin'))->postJson('/api/users', [
            'name' => 'Chong Kah Yan',
            'email' => 'chong.ky@student.tarc.edu.my',
            'role' => 'student',
            'student_number' => '26WMR10001',
            'cohort_id' => $cohort->id,
        ]);
        $this->assertStandardApiEnvelope($studentResp, 201);
        $this->assertSame('student', $studentResp->json('data.role'));
        $this->assertDatabaseHas('students', ['student_number' => '26WMR10001', 'cohort_id' => $cohort->id]);

        // 2. Provision Tutor
        $tutorResp = $this->withToken($this->tokenFor('admin'))->postJson('/api/users', [
            'name' => 'Dr. Lee Kah Seng',
            'email' => 'tutor.lee@tarc.edu.my',
            'role' => 'tutor',
            'staff_number' => 'STF-2088',
            'faculty_id' => $faculty->id,
        ]);
        $this->assertStandardApiEnvelope($tutorResp, 201);
        $this->assertSame('tutor', $tutorResp->json('data.role'));
        $this->assertDatabaseHas('tutors', ['staff_number' => 'STF-2088', 'faculty_id' => $faculty->id]);

        // 3. Provision Parent with linked student
        $parentResp = $this->withToken($this->tokenFor('admin'))->postJson('/api/users', [
            'name' => 'Mr. Chong Parent',
            'email' => 'parent.chong@example.com',
            'role' => 'parent',
            'student_ids' => [$studentWei->id],
        ]);
        $this->assertStandardApiEnvelope($parentResp, 201);
        $this->assertSame('parent', $parentResp->json('data.role'));
        $parentUser = User::query()->where('email', 'parent.chong@example.com')->firstOrFail();
        $this->assertTrue($parentUser->children()->where('students.id', $studentWei->id)->exists());

        // 4. Provision Admin
        $adminResp = $this->withToken($this->tokenFor('admin'))->postJson('/api/users', [
            'name' => 'Dr. Nurul Admin',
            'email' => 'admin.nurul@tarc.edu.my',
            'role' => 'faculty_admin',
            'staff_number' => 'ADM-2088',
            'faculty_id' => $faculty->id,
        ]);
        $this->assertStandardApiEnvelope($adminResp, 201);
        $this->assertSame('admin', $adminResp->json('data.role'));
        $this->assertSame('faculty_admin', $adminResp->json('data.canonical_role'));
        $this->assertTrue(Admin::query()->where('staff_number', 'ADM-2088')->exists());

        // Verify Module 6 audit logs were recorded for all 4 provisioned accounts
        $provisionedLogsCount = Log::query()
            ->where('module', 'users')
            ->where('event_type', 'user_provisioned')
            ->whereNotNull('blockchain_tx_hash')
            ->count();
        // 1 seeded + 4 newly provisioned = 5
        $this->assertGreaterThanOrEqual(5, $provisionedLogsCount);
    }

    public function test_user_provisioning_consumes_module1_catalog_http_api_when_enabled(): void
    {
        $faculty = Faculty::query()->where('code', 'FOCS')->firstOrFail();

        config([
            'audit_user.integration.catalog_http_enabled' => true,
            'audit_user.integration.catalog_base_url' => 'http://127.0.0.1:8001',
        ]);

        Http::fake([
            'http://127.0.0.1:8001/api/faculty*' => Http::response([
                'status' => 'ok',
                'data' => [
                    'faculties' => [
                        [
                            'id' => $faculty->id,
                            'code' => $faculty->code,
                            'name' => $faculty->name,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $adminToken = $this->tokenFor('admin');

        $response = $this->withToken($adminToken)->postJson('/api/users', [
            'name' => 'Dr. Catalog Verified Tutor',
            'email' => 'tutor.catalog@tarc.edu.my',
            'role' => 'tutor',
            'staff_number' => 'STF-3099',
            'faculty_id' => $faculty->id,
        ]);

        $this->assertStandardApiEnvelope($response, 201);

        // Bug #5: forwards the authenticated admin caller's Bearer token to Module 1 (AuthenticateApiUser)
        Http::assertSent(function (HttpClientRequest $request) use ($adminToken): bool {
            return $request->method() === 'GET'
                && str_starts_with($request->url(), 'http://127.0.0.1:8001/api/faculty')
                && $request->hasHeader('X-Request-Id')
                && $request->hasHeader('X-Timestamp')
                && $request->hasHeader('Authorization', 'Bearer '.$adminToken);
        });

        $latestAudit = Log::query()
            ->where('event_type', 'user_provisioned')
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame('module1_http', $latestAudit->action_payload['catalog_source'] ?? null);

        // Fallback to configured catalog_bearer_token when request uses session auth (no caller Bearer token)
        config(['audit_user.integration.catalog_bearer_token' => 'configured-module1-catalog-token']);
        $adminUser = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();

        $this->flushHeaders();
        Auth::forgetGuards();
        $sessionResp = $this->actingAs($adminUser)->postJson('/api/users', [
            'name' => 'Dr. Catalog Fallback Tutor',
            'email' => 'tutor.catalog.fallback@tarc.edu.my',
            'role' => 'tutor',
            'staff_number' => 'STF-3100',
            'faculty_id' => $faculty->id,
        ]);
        $this->assertStandardApiEnvelope($sessionResp, 201);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->method() === 'GET'
                && str_starts_with($request->url(), 'http://127.0.0.1:8001/api/faculty')
                && $request->hasHeader('Authorization', 'Bearer configured-module1-catalog-token');
        });
    }

    public function test_user_profile_bola_and_mass_assignment_protection(): void
    {
        $studentWei = User::query()->where('email', 'student.wei@tarc.edu.my')->firstOrFail();
        $studentTan = User::query()->where('email', 'student.tan@tarc.edu.my')->firstOrFail();
        $originalTokenHash = $studentWei->api_token_hash;

        // Can view own profile
        $selfView = $this->withToken($this->tokenFor('student-wei'))
            ->getJson("/api/users/{$studentWei->id}");
        $this->assertStandardApiEnvelope($selfView, 200);
        $this->assertSame($studentWei->id, $selfView->json('data.id'));

        // Cannot view or update another user (403 BOLA)
        $otherView = $this->withToken($this->tokenFor('student-wei'))
            ->getJson("/api/users/{$studentTan->id}");
        $this->assertStandardApiEnvelope($otherView, 403);

        $otherUpdate = $this->withToken($this->tokenFor('student-wei'))
            ->patchJson("/api/users/{$studentTan->id}", [
                'name' => 'Hijacked Name',
            ]);
        $this->assertStandardApiEnvelope($otherUpdate, 403);

        // Mass-assignment attempt on own profile: role, status, google_sub, api_token_hash MUST NOT change
        $selfUpdate = $this->withToken($this->tokenFor('student-wei'))
            ->patchJson("/api/users/{$studentWei->id}", [
                'name' => 'Lim Jia Wei Updated',
                'profile_picture_url' => 'https://cdn.tarc.edu.my/avatars/wei.png',
                'role' => 'admin',
                'status' => 'suspended',
                'google_sub' => 'attacker-injected-sub',
                'api_token_hash' => hash('sha256', 'attacker-token'),
            ]);
        $this->assertStandardApiEnvelope($selfUpdate, 200);
        $this->assertSame('Lim Jia Wei Updated', $selfUpdate->json('data.name'));
        $this->assertSame('https://cdn.tarc.edu.my/avatars/wei.png', $selfUpdate->json('data.profile_picture_url'));
        $this->assertSame('student', $selfUpdate->json('data.role'));
        $this->assertSame('active', $selfUpdate->json('data.status'));

        $freshWei = $studentWei->fresh();
        $this->assertSame(UserRole::Student, $freshWei->role);
        $this->assertSame(UserStatus::Active, $freshWei->status);
        $this->assertSame($originalTokenHash, $freshWei->api_token_hash);
        $this->assertNotSame('attacker-injected-sub', $freshWei->google_sub);
    }

    public function test_faculty_admin_can_suspend_and_activate_users_but_cannot_self_suspend(): void
    {
        $admin = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();
        $studentWei = User::query()->where('email', 'student.wei@tarc.edu.my')->firstOrFail();

        // Non-admin forbidden
        $forbidden = $this->withToken($this->tokenFor('tutor-ong'))
            ->patchJson("/api/users/{$studentWei->id}/status", ['status' => 'suspended']);
        $this->assertStandardApiEnvelope($forbidden, 403);

        // Admin suspends student
        $suspendResp = $this->withToken($this->tokenFor('admin'))
            ->patchJson("/api/users/{$studentWei->id}/status", [
                'status' => 'suspended',
                'reason' => 'Disciplinary review',
            ]);
        $this->assertStandardApiEnvelope($suspendResp, 200);
        $this->assertSame('suspended', $suspendResp->json('data.status'));
        $this->assertSame(UserStatus::Suspended, $studentWei->fresh()->status);

        $this->assertDatabaseHas('logs', [
            'module' => 'users',
            'event_type' => 'user_status_changed',
            'user_id' => $admin->id,
        ]);

        // Admin reactivates student
        $activateResp = $this->withToken($this->tokenFor('admin'))
            ->patchJson("/api/users/{$studentWei->id}/status", [
                'status' => 'active',
                'reason' => 'Review cleared',
            ]);
        $this->assertStandardApiEnvelope($activateResp, 200);
        $this->assertSame('active', $activateResp->json('data.status'));
        $this->assertSame(UserStatus::Active, $studentWei->fresh()->status);

        // Admin cannot self-suspend (409 Conflict)
        $selfSuspend = $this->withToken($this->tokenFor('admin'))
            ->patchJson("/api/users/{$admin->id}/status", [
                'status' => 'suspended',
                'reason' => 'Accidental self lock',
            ]);
        $this->assertStandardApiEnvelope($selfSuspend, 409);
        $this->assertSame(UserStatus::Active, $admin->fresh()->status);
    }

    public function test_login_audit_updates_last_login_anchors_audit_log_and_consumes_module5_notification_local_and_http(): void
    {
        Mail::fake();

        $studentWei = User::query()->where('email', 'student.wei@tarc.edu.my')->firstOrFail();
        $tutorOng = User::query()->where('email', 'tutor.ong@tarc.edu.my')->firstOrFail();

        // 1. Local fallback mode
        config(['audit_user.integration.notification_http_enabled' => false]);

        $localResp = $this->withToken($this->tokenFor('student-wei'))
            ->postJson('/api/users/login-audit', [
                'user_agent' => 'AttendChain-WebTest/1.0',
            ]);
        $this->assertStandardApiEnvelope($localResp, 201);
        $this->assertNotNull($studentWei->fresh()->last_login_at);
        $this->assertSame('local', $localResp->json('data.login_alert.transport'));
        $this->assertTrue($localResp->json('data.login_alert.dispatched'));

        $auditLogId = (int) $localResp->json('data.audit_log_id');
        $auditLog = Log::query()->findOrFail($auditLogId);
        $this->assertSame('user_login', $auditLog->event_type);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $auditLog->blockchain_tx_hash);

        $this->assertDatabaseHas('notifications', [
            'recipient_user_id' => $studentWei->id,
            'event_type' => NotificationRecord::EVENT_LOGIN_ALERT,
        ]);

        // 2. HTTP consumption mode -> POST /api/notifications/dispatch
        config([
            'audit_user.integration.notification_http_enabled' => true,
            'audit_user.integration.notification_base_url' => 'http://127.0.0.1:8000',
        ]);

        Http::fake([
            'http://127.0.0.1:8000/api/notifications/dispatch*' => Http::response([
                'status' => 'ok',
                'data' => ['id' => 888],
            ], 201),
        ]);

        $httpResp = $this->withToken($this->tokenFor('tutor-ong'))
            ->postJson('/api/users/login-audit', [
                'user_agent' => 'AttendChain-TutorApp/2.0',
            ]);
        $this->assertStandardApiEnvelope($httpResp, 201);
        $this->assertSame('http', $httpResp->json('data.login_alert.transport'));
        $this->assertTrue($httpResp->json('data.login_alert.dispatched'));
        $this->assertNotNull($tutorOng->fresh()->last_login_at);

        Http::assertSent(function (HttpClientRequest $request) use ($tutorOng): bool {
            return $request->method() === 'POST'
                && $request->url() === 'http://127.0.0.1:8000/api/notifications/dispatch'
                && $request->hasHeader('Authorization', 'Bearer '.$this->internalToken)
                && $request->hasHeader('X-Request-Id')
                && (int) $request['recipient_user_id'] === (int) $tutorOng->id
                && $request['event_type'] === NotificationRecord::EVENT_LOGIN_ALERT;
        });
    }

    public function test_inter_module_role_and_parent_link_endpoints_work_for_internal_service_and_admin(): void
    {
        $admin = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();
        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $studentTan = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        // Internal service token resolves role, lists parent links, and verifies links
        $roleInternal = $this->withToken($this->internalToken)
            ->getJson('/api/users/role?email=student.wei@tarc.edu.my');
        $this->assertStandardApiEnvelope($roleInternal, 200);
        $this->assertSame('student', $roleInternal->json('data.canonical_role'));
        $this->assertSame($studentWei->id, $roleInternal->json('data.student_id'));

        $linksInternal = $this->withToken($this->internalToken)
            ->getJson("/api/users/parent-links?parent_user_id={$parentLim->id}");
        $this->assertStandardApiEnvelope($linksInternal, 200);
        $this->assertContains($studentWei->id, $linksInternal->json('data.linked_student_ids'));

        $verifyTrueInternal = $this->withToken($this->internalToken)
            ->getJson("/api/users/parent-links/verify?parent_user_id={$parentLim->id}&student_id={$studentWei->id}");
        $this->assertStandardApiEnvelope($verifyTrueInternal, 200);
        $this->assertTrue($verifyTrueInternal->json('data.linked'));

        $verifyFalseInternal = $this->withToken($this->internalToken)
            ->getJson("/api/users/parent-links/verify?parent_user_id={$parentLim->id}&student_id={$studentTan->id}");
        $this->assertStandardApiEnvelope($verifyFalseInternal, 200);
        $this->assertFalse($verifyFalseInternal->json('data.linked'));

        // Faculty Admin can also access all 3 endpoints
        $roleAdmin = $this->withToken($this->tokenFor('admin'))
            ->getJson("/api/users/role?user_id={$admin->id}");
        $this->assertStandardApiEnvelope($roleAdmin, 200);
        $this->assertSame('faculty_admin', $roleAdmin->json('data.canonical_role'));

        $linksAdmin = $this->withToken($this->tokenFor('admin'))
            ->getJson('/api/users/parent-links');
        $this->assertStandardApiEnvelope($linksAdmin, 200);
        $this->assertGreaterThanOrEqual(3, (int) $linksAdmin->json('data.total_links'));

        $verifyAdmin = $this->withToken($this->tokenFor('admin'))
            ->getJson("/api/users/parent-links/verify?parent_user_id={$parentLim->id}&student_id={$studentWei->id}");
        $this->assertStandardApiEnvelope($verifyAdmin, 200);
        $this->assertTrue($verifyAdmin->json('data.linked'));

        // Student cannot query another user's role
        $forbiddenRole = $this->withToken($this->tokenFor('student-wei'))
            ->getJson("/api/users/role?user_id={$admin->id}");
        $this->assertStandardApiEnvelope($forbiddenRole, 403);
    }

    public function test_parent_student_linking_invitation_lifecycle_single_use_expiry_email_restriction_and_revocation(): void
    {
        Mail::fake();

        $parentLim = User::query()->where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $studentTan = Student::query()->where('student_number', '25WMR09803')->firstOrFail();
        $studentTanUser = User::query()->where('email', 'student.tan@tarc.edu.my')->firstOrFail();

        // 1. Student Tan creates a single-use invitation code
        $createResp = $this->withToken($this->tokenFor('student-tan'))
            ->postJson('/api/users/parent-links/invitations', [
                'ttl_minutes' => 60,
            ]);
        $this->assertStandardApiEnvelope($createResp, 201);

        $plainCode = (string) $createResp->json('data.invite_code');
        $invitationId = (int) $createResp->json('data.invitation.id');
        $this->assertStringStartsWith('ATT-', $plainCode);
        $this->assertArrayNotHasKey('code_hash', (array) $createResp->json('data.invitation'));

        // Database stores ONLY SHA-256 hash — never plaintext invite code
        $rawRow = DB::table('parent_link_invitations')->where('id', $invitationId)->first();
        $this->assertNotNull($rawRow);
        $this->assertSame(hash('sha256', strtoupper($plainCode)), $rawRow->code_hash);
        $this->assertNotSame($plainCode, $rawRow->code_hash);
        $this->assertStringNotContainsString($plainCode, json_encode((array) $rawRow));

        // 2. Parent Lim redeems the invite code -> 200, creates parent_student row, notifies student & parent, audits in M6
        $acceptResp = $this->withToken($this->tokenFor('parent-lim'))
            ->postJson('/api/users/parent-links/accept', [
                'invite_code' => $plainCode,
            ]);
        $this->assertStandardApiEnvelope($acceptResp, 200);
        $this->assertTrue($acceptResp->json('data.linked'));
        $this->assertSame(ParentLinkInvitation::STATUS_ACCEPTED, $acceptResp->json('data.invitation.status'));
        $this->assertSame($parentLim->id, $acceptResp->json('data.parent_user_id'));

        $this->assertTrue($parentLim->children()->where('students.id', $studentTan->id)->exists());
        $this->assertDatabaseHas('parent_link_invitations', [
            'id' => $invitationId,
            'status' => ParentLinkInvitation::STATUS_ACCEPTED,
            'accepted_by_parent_user_id' => $parentLim->id,
        ]);

        // Both Parent Lim and Student Tan received Module 5 notifications
        $this->assertDatabaseHas('notifications', [
            'recipient_user_id' => $parentLim->id,
            'student_id' => $studentTan->id,
            'event_type' => NotificationRecord::EVENT_ENROLLMENT,
        ]);
        $this->assertDatabaseHas('notifications', [
            'recipient_user_id' => $studentTanUser->id,
            'student_id' => $studentTan->id,
            'event_type' => NotificationRecord::EVENT_ENROLLMENT,
        ]);

        // Module 6 blockchain audit event recorded
        $this->assertDatabaseHas('logs', [
            'module' => 'users',
            'event_type' => 'parent_link_accepted',
            'user_id' => $parentLim->id,
        ]);

        // 3. Reusing the same invite code fails with 409 (single-use enforcement)
        $reuseResp = $this->withToken($this->tokenFor('parent-lim'))
            ->postJson('/api/users/parent-links/accept', [
                'invite_code' => $plainCode,
            ]);
        $this->assertStandardApiEnvelope($reuseResp, 409);

        // 4. Expired invite code fails with 410
        $expiredCreate = $this->withToken($this->tokenFor('student-tan'))
            ->postJson('/api/users/parent-links/invitations');
        $this->assertStandardApiEnvelope($expiredCreate, 201);
        $expiredCode = (string) $expiredCreate->json('data.invite_code');
        $expiredId = (int) $expiredCreate->json('data.invitation.id');

        ParentLinkInvitation::query()
            ->where('id', $expiredId)
            ->update(['expires_at' => now()->subMinutes(10)]);

        $expiredRedeem = $this->withToken($this->tokenFor('parent-lim'))
            ->postJson('/api/users/parent-links/accept', [
                'invite_code' => $expiredCode,
            ]);
        $this->assertStandardApiEnvelope($expiredRedeem, 410);
        $this->assertSame(
            ParentLinkInvitation::STATUS_EXPIRED,
            ParentLinkInvitation::query()->findOrFail($expiredId)->status
        );

        // 5. Email-restricted invite rejects a different parent with 403
        $restrictedCreate = $this->withToken($this->tokenFor('student-wei'))
            ->postJson('/api/users/parent-links/invitations', [
                'parent_email' => 'parent.tan@tarc.edu.my',
            ]);
        $this->assertStandardApiEnvelope($restrictedCreate, 201);
        $restrictedCode = (string) $restrictedCreate->json('data.invite_code');

        $wrongParentResp = $this->withToken($this->tokenFor('parent-lim'))
            ->postJson('/api/users/parent-links/accept', [
                'invite_code' => $restrictedCode,
            ]);
        $this->assertStandardApiEnvelope($wrongParentResp, 403);

        // 6. Revoking parent-student link removes pivot row and logs Module 6 audit event
        $revokeResp = $this->withToken($this->tokenFor('parent-lim'))
            ->deleteJson("/api/users/parent-links/{$studentTan->id}");
        $this->assertStandardApiEnvelope($revokeResp, 200);
        $this->assertFalse($revokeResp->json('data.linked'));
        $this->assertFalse($parentLim->children()->where('students.id', $studentTan->id)->exists());

        $this->assertDatabaseHas('logs', [
            'module' => 'users',
            'event_type' => 'parent_link_revoked',
            'user_id' => $parentLim->id,
        ]);
    }

    public function test_parent_invite_rate_limiting_returns_429_in_standard_envelope(): void
    {
        Cache::flush();
        config(['audit_user.rate_limits.parent_invite' => 2]);

        $token = $this->tokenFor('parent-lim');

        // Reset in-memory Auth guards between requests to simulate independent stateless HTTP API calls.
        Auth::forgetGuards();
        $first = $this->withToken($token)->postJson('/api/users/parent-links/accept', [
            'invite_code' => 'ATT-UNKNOWN0001',
        ]);
        $this->assertStandardApiEnvelope($first, 404);

        Auth::forgetGuards();
        $second = $this->withToken($token)->postJson('/api/users/parent-links/accept', [
            'invite_code' => 'ATT-UNKNOWN0002',
        ]);
        $this->assertStandardApiEnvelope($second, 404);

        Auth::forgetGuards();
        $third = $this->withToken($token)->postJson('/api/users/parent-links/accept', [
            'invite_code' => 'ATT-UNKNOWN0003',
        ]);
        $this->assertStandardApiEnvelope($third, 429);
        $this->assertSame('Too Many Requests', $third->json('title'));
        $this->assertIsArray($third->json('data'));
        $this->assertArrayHasKey('retry_after', $third->json('data'));
        $this->assertIsNumeric($third->json('data.retry_after'));
    }

    public function test_parent_link_invitation_revocation_lifecycle_and_authorization(): void
    {
        Mail::fake();

        $studentTanUser = User::query()->where('email', 'student.tan@tarc.edu.my')->firstOrFail();
        $adminUser = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();

        // 1. Student Tan creates a pending invitation
        $createOwn = $this->withToken($this->tokenFor('student-tan'))
            ->postJson('/api/users/parent-links/invitations', ['ttl_minutes' => 60]);
        $this->assertStandardApiEnvelope($createOwn, 201);
        $ownInviteId = (int) $createOwn->json('data.invitation.id');
        $ownInviteCode = (string) $createOwn->json('data.invite_code');

        // 2. Another student (Student Wei) cannot revoke Student Tan's invitation -> 403
        $otherStudentRevoke = $this->withToken($this->tokenFor('student-wei'))
            ->deleteJson("/api/users/parent-links/invitations/{$ownInviteId}");
        $this->assertStandardApiEnvelope($otherStudentRevoke, 403);

        // 3. Student Tan revokes own pending invitation -> 200, status revoked, revoked_at set, audit logged
        $revokeOwn = $this->withToken($this->tokenFor('student-tan'))
            ->deleteJson("/api/users/parent-links/invitations/{$ownInviteId}");
        $this->assertStandardApiEnvelope($revokeOwn, 200);
        $this->assertSame('Parent Link Invitation Revoked', $revokeOwn->json('title'));
        $this->assertSame(ParentLinkInvitation::STATUS_REVOKED, $revokeOwn->json('data.status'));
        $this->assertNotNull($revokeOwn->json('data.revoked_at'));

        $freshOwn = ParentLinkInvitation::query()->findOrFail($ownInviteId);
        $this->assertSame(ParentLinkInvitation::STATUS_REVOKED, $freshOwn->status);
        $this->assertNotNull($freshOwn->revoked_at);

        $this->assertDatabaseHas('logs', [
            'module' => 'users',
            'event_type' => 'parent_link_invitation_revoked',
            'user_id' => $studentTanUser->id,
        ]);

        // Parent subsequently trying to redeem the revoked invitation receives 409
        $redeemRevoked = $this->withToken($this->tokenFor('parent-lim'))
            ->postJson('/api/users/parent-links/accept', ['invite_code' => $ownInviteCode]);
        $this->assertStandardApiEnvelope($redeemRevoked, 409);

        // Re-revoking an already-revoked invitation returns 409
        $revokeAgain = $this->withToken($this->tokenFor('student-tan'))
            ->deleteJson("/api/users/parent-links/invitations/{$ownInviteId}");
        $this->assertStandardApiEnvelope($revokeAgain, 409);

        // 4. Faculty Admin can revoke a student's pending invitation -> 200
        $createForAdmin = $this->withToken($this->tokenFor('student-tan'))
            ->postJson('/api/users/parent-links/invitations');
        $this->assertStandardApiEnvelope($createForAdmin, 201);
        $adminTargetId = (int) $createForAdmin->json('data.invitation.id');

        $adminRevoke = $this->withToken($this->tokenFor('admin'))
            ->deleteJson("/api/users/parent-links/invitations/{$adminTargetId}");
        $this->assertStandardApiEnvelope($adminRevoke, 200);
        $this->assertSame(ParentLinkInvitation::STATUS_REVOKED, $adminRevoke->json('data.status'));
        $this->assertDatabaseHas('logs', [
            'module' => 'users',
            'event_type' => 'parent_link_invitation_revoked',
            'user_id' => $adminUser->id,
        ]);

        // 5. Revoking an already-accepted invitation returns 409
        $createAccepted = $this->withToken($this->tokenFor('student-tan'))
            ->postJson('/api/users/parent-links/invitations');
        $this->assertStandardApiEnvelope($createAccepted, 201);
        $acceptedId = (int) $createAccepted->json('data.invitation.id');
        $acceptedCode = (string) $createAccepted->json('data.invite_code');

        $acceptResp = $this->withToken($this->tokenFor('parent-lim'))
            ->postJson('/api/users/parent-links/accept', ['invite_code' => $acceptedCode]);
        $this->assertStandardApiEnvelope($acceptResp, 200);

        $revokeAccepted = $this->withToken($this->tokenFor('student-tan'))
            ->deleteJson("/api/users/parent-links/invitations/{$acceptedId}");
        $this->assertStandardApiEnvelope($revokeAccepted, 409);

        // 6. Revoking an expired invitation returns 410
        $createExpired = $this->withToken($this->tokenFor('student-tan'))
            ->postJson('/api/users/parent-links/invitations');
        $this->assertStandardApiEnvelope($createExpired, 201);
        $expiredId = (int) $createExpired->json('data.invitation.id');

        ParentLinkInvitation::query()
            ->where('id', $expiredId)
            ->update(['expires_at' => now()->subMinutes(15)]);

        $revokeExpired = $this->withToken($this->tokenFor('student-tan'))
            ->deleteJson("/api/users/parent-links/invitations/{$expiredId}");
        $this->assertStandardApiEnvelope($revokeExpired, 410);
        $this->assertSame(
            ParentLinkInvitation::STATUS_EXPIRED,
            ParentLinkInvitation::query()->findOrFail($expiredId)->status
        );
    }

    public function test_personal_api_token_rotation_and_revocation_endpoints(): void
    {
        $studentWei = User::query()->where('email', 'student.wei@tarc.edu.my')->firstOrFail();
        $originalToken = $this->tokenFor('student-wei');

        // 1. POST /api/users/me/token rotates token, returns 201 with 64-hex access_token & Cache-Control: no-store
        $rotateResp = $this->withToken($originalToken)
            ->postJson('/api/users/me/token');

        $this->assertStandardApiEnvelope($rotateResp, 201);
        $this->assertSame('API Token Rotated', $rotateResp->json('title'));
        $this->assertStringContainsString('no-store', (string) $rotateResp->headers->get('Cache-Control'));

        $newToken = (string) $rotateResp->json('data.access_token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $newToken);
        $this->assertNotSame($originalToken, $newToken);
        $this->assertSame('Bearer', $rotateResp->json('data.token_type'));

        // Database stores ONLY SHA-256 hash — never plaintext token
        $rawHashInDb = (string) DB::table('users')->where('id', $studentWei->id)->value('api_token_hash');
        $this->assertSame(hash('sha256', $newToken), $rawHashInDb);
        $this->assertNotSame($newToken, $rawHashInDb);

        // Audit log records api_token_rotated without leaking plaintext token
        $rotateAuditId = (int) $rotateResp->json('data.audit_log_id');
        $rotateAudit = Log::query()->findOrFail($rotateAuditId);
        $this->assertSame('api_token_rotated', $rotateAudit->event_type);
        $this->assertStringNotContainsString($newToken, (string) $rotateAudit->action);
        $this->assertStringNotContainsString($newToken, (string) $rotateAudit->summarize_message);
        $this->assertStringNotContainsString($newToken, (string) json_encode($rotateAudit->action_payload));

        // Old token stops working (401)
        Auth::forgetGuards();
        $oldTokenResp = $this->withToken($originalToken)->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($oldTokenResp, 401);

        // New token works on GET /api/users/me (200)
        Auth::forgetGuards();
        $newTokenResp = $this->withToken($newToken)->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($newTokenResp, 200);
        $this->assertSame($studentWei->id, $newTokenResp->json('data.id'));

        // 2. DELETE /api/users/me/token clears api_token_hash and logs api_token_revoked
        Auth::forgetGuards();
        $revokeResp = $this->withToken($newToken)->deleteJson('/api/users/me/token');
        $this->assertStandardApiEnvelope($revokeResp, 200);
        $this->assertSame('API Token Revoked', $revokeResp->json('title'));
        $this->assertTrue($revokeResp->json('data.revoked'));
        $this->assertTrue($revokeResp->json('data.had_active_token'));
        $this->assertStringContainsString('no-store', (string) $revokeResp->headers->get('Cache-Control'));

        $this->assertNull(DB::table('users')->where('id', $studentWei->id)->value('api_token_hash'));

        $this->assertDatabaseHas('logs', [
            'module' => 'users',
            'event_type' => 'api_token_revoked',
            'user_id' => $studentWei->id,
        ]);

        // Subsequent request with the revoked token returns 401
        Auth::forgetGuards();
        $afterRevokeResp = $this->withToken($newToken)->getJson('/api/users/me');
        $this->assertStandardApiEnvelope($afterRevokeResp, 401);
    }
}
