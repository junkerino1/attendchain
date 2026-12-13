<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Cohort;
use App\Models\Faculty;
use App\Models\ParentLinkInvitation;
use App\Models\Programme;
use App\Models\Student;
use App\Models\User;
use App\Services\ApiJwt;
use App\Services\GoogleIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use stdClass;
use Tests\TestCase;

class ParentGoogleOAuthLoginTest extends TestCase
{
    use RefreshDatabase;

    private string $tempLedgerPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempLedgerPath = sys_get_temp_dir().'/attendchain_parent_oauth_'.uniqid('', true).'.json';

        config([
            'services.api_jwt_secret' => str_repeat('a', 64),
            'services.google.client_id' => 'test-google-client-id',
            'services.google.student_hosted_domain' => 'student.tarc.edu.my',
            'services.google.staff_hosted_domain' => 'tarc.edu.my',
            'attendchain.mail.mailer' => 'array',
            'audit_user.blockchain.driver' => 'embedded',
            'audit_user.blockchain.embedded_ledger_path' => $this->tempLedgerPath,
            'audit_user.ai.driver' => 'rule_based',
            'audit_user.integration.notification_http_enabled' => false,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->tempLedgerPath) && is_file($this->tempLedgerPath)) {
            @unlink($this->tempLedgerPath);
        }

        parent::tearDown();
    }

    private function createStudentUser(string $email, string $studentNumber): array
    {
        $faculty = Faculty::query()->create(['code' => 'FOCS', 'name' => 'Faculty of Computing']);
        $programme = Programme::query()->create([
            'faculty_id' => $faculty->id,
            'code' => 'RDS',
            'name' => 'Data Science',
        ]);
        $cohort = Cohort::query()->create([
            'programme_id' => $programme->id,
            'intake_code' => '202605',
            'start_year' => 2026,
        ]);

        $user = User::query()->create([
            'name' => 'Chaw Chun Jia',
            'email' => $email,
        ]);
        $user->forceFill([
            'role' => UserRole::Student,
            'status' => UserStatus::Active,
        ])->save();

        $student = Student::query()->create([
            'user_id' => $user->id,
            'cohort_id' => $cohort->id,
            'student_number' => $studentNumber,
        ]);

        return [$user, $student];
    }

    private function mockGoogleClaims(array $claims): void
    {
        $this->mock(GoogleIdentity::class, function ($mock) use ($claims): void {
            $mock->shouldReceive('verify')
                ->once()
                ->andReturn((object) $claims);
        });
    }

    public function test_invited_parent_with_gmail_can_sign_in_via_google_oauth_and_redeem_invitation(): void
    {
        Mail::fake();

        [$studentUser, $student] = $this->createStudentUser('chawcj-wm23@student.tarc.edu.my', '26WMR10015');
        $studentJwt = app(ApiJwt::class)->issue($studentUser);

        // Student invites parent chunjia050614@gmail.com (who does not yet have a users row)
        $inviteResponse = $this->withToken($studentJwt)
            ->postJson('/api/users/parent-links/invitations', [
                'parent_email' => 'chunjia050614@gmail.com',
                'ttl_minutes' => 60,
            ]);
        $inviteResponse->assertStatus(201);
        $inviteCode = (string) $inviteResponse->json('data.invite_code');

        $this->assertDatabaseMissing('users', ['email' => 'chunjia050614@gmail.com']);

        // Invited parent signs in with Google OAuth using normal @gmail.com email
        $this->mockGoogleClaims([
            'sub' => 'google-sub-parent-chunjia',
            'email' => 'ChunJia050614@gmail.com',
            'email_verified' => true,
            'name' => 'Chun Jia Parent',
        ]);

        $loginResponse = $this->postJson('/api/auth/google', [
            'credential' => 'fake-google-id-token',
        ]);

        $loginResponse->assertOk();
        $loginResponse->assertJsonPath('data.user.email', 'chunjia050614@gmail.com');
        $loginResponse->assertJsonPath('data.user.role', 'parent');
        $parentToken = (string) $loginResponse->json('data.access_token');
        $this->assertNotSame('', $parentToken);

        $parentUser = User::query()->where('email', 'chunjia050614@gmail.com')->first();
        $this->assertNotNull($parentUser);
        $this->assertSame(UserRole::Parent, $parentUser->role);
        $this->assertSame(UserStatus::Active, $parentUser->status);
        $this->assertSame('google-sub-parent-chunjia', $parentUser->google_sub);
        $this->assertNotNull($parentUser->email_verified_at);

        // Parent redeems the invitation code and establishes the link
        $acceptResponse = $this->withToken($parentToken)
            ->postJson('/api/users/parent-links/accept', [
                'invite_code' => $inviteCode,
            ]);
        $acceptResponse->assertOk();
        $this->assertTrue($acceptResponse->json('data.linked'));
        $this->assertTrue($parentUser->children()->where('students.id', $student->id)->exists());

        // Subsequent Google OAuth sign-in continues working after the invitation is accepted
        $this->mockGoogleClaims([
            'sub' => 'google-sub-parent-chunjia',
            'email' => 'chunjia050614@gmail.com',
            'email_verified' => true,
            'name' => 'Chun Jia Parent',
        ]);

        $secondLogin = $this->postJson('/api/auth/google', [
            'credential' => 'fake-google-id-token-2',
        ]);
        $secondLogin->assertOk();
        $secondLogin->assertJsonPath('data.user.id', $parentUser->id);
    }

    public function test_invited_parent_with_non_gmail_personal_email_can_sign_in_via_google_oauth(): void
    {
        Mail::fake();

        [$studentUser] = $this->createStudentUser('chawcj-wm23@student.tarc.edu.my', '26WMR10015');
        $studentJwt = app(ApiJwt::class)->issue($studentUser);

        $this->withToken($studentJwt)
            ->postJson('/api/users/parent-links/invitations', [
                'parent_email' => 'parent.guardian@outlook.com',
                'ttl_minutes' => 60,
            ])
            ->assertStatus(201);

        $this->mockGoogleClaims([
            'sub' => 'google-sub-outlook-parent',
            'email' => 'parent.guardian@outlook.com',
            'email_verified' => true,
            'name' => 'Guardian Outlook',
        ]);

        $response = $this->postJson('/api/auth/google', [
            'credential' => 'fake-google-id-token',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.user.email', 'parent.guardian@outlook.com');
        $response->assertJsonPath('data.user.role', 'parent');
    }

    public function test_uninvited_expired_and_revoked_parent_emails_are_rejected_with_403(): void
    {
        Mail::fake();

        [$studentUser, $student] = $this->createStudentUser('chawcj-wm23@student.tarc.edu.my', '26WMR10015');

        // Expired invitation
        ParentLinkInvitation::query()->create([
            'student_id' => $student->id,
            'created_by_user_id' => $studentUser->id,
            'parent_email' => 'expired.parent@gmail.com',
            'code_hash' => hash('sha256', 'ATT-EXPIRED00001'),
            'code_prefix' => 'ATT-EXPI',
            'status' => ParentLinkInvitation::STATUS_PENDING,
            'expires_at' => now()->subMinute(),
        ]);

        // Revoked invitation
        ParentLinkInvitation::query()->create([
            'student_id' => $student->id,
            'created_by_user_id' => $studentUser->id,
            'parent_email' => 'revoked.parent@gmail.com',
            'code_hash' => hash('sha256', 'ATT-REVOKED00001'),
            'code_prefix' => 'ATT-REVO',
            'status' => ParentLinkInvitation::STATUS_REVOKED,
            'expires_at' => now()->addHour(),
            'revoked_at' => now(),
        ]);

        foreach (['uninvited@gmail.com', 'expired.parent@gmail.com', 'revoked.parent@gmail.com'] as $index => $email) {
            $this->mockGoogleClaims([
                'sub' => 'google-sub-blocked-'.$index,
                'email' => $email,
                'email_verified' => true,
                'name' => 'Blocked User',
            ]);

            $this->postJson('/api/auth/google', ['credential' => 'fake-token'])
                ->assertStatus(403);

            $this->assertDatabaseMissing('users', ['email' => $email]);
        }
    }
}
