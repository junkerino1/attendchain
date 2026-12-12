<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Attendance\AttendanceAuditDeliveryService;
use App\Services\Attendance\AttendanceAuditHttpClient;
use App\Services\Attendance\AttendanceHistory;
use App\Services\Attendance\AttendanceLeaveService;
use App\Services\Attendance\AttendanceLifecycleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class AttendanceAuditReliabilityTest extends AttendanceTestCase
{
    private array $remote = [];
    private array $submissions = [];
    private bool $submissionDown = false;
    private bool $verificationDown = false;
    private bool $invalidProof = false;
    private bool $lostCreationResponse = false;
    private bool $anchored = true;
    private bool $anchorDown = false;
    private ?\Closure $duringSubmission = null;
    private ?\Closure $alterProof = null;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        DB::commit(); // Only the isolated in-memory m2_test connection; test real afterCommit semantics.
        config(['attendance.audit_api_url' => 'http://127.0.0.1:9906/api/audit-logs',
            'attendance.audit_management_token' => 'isolated-admin-token',
            'attendchain.integration.internal_api_token' => 'isolated-internal-token',
            'audit_user.security.hmac_secret' => 'isolated-hmac',
            'audit_user.auto_audit.enabled' => false]);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->provider($request));
    }

    private function enable(): void
    {
        config(['attendance.audit_delivery_enabled' => true, 'audit_user.auto_audit.enabled' => true]);
    }

    private function provider(Request $request)
    {
        $this->assertSame('m2_test', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(0, DB::transactionLevel(), 'HTTP must be outside ALL attendance locks.');
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/api/audit-logs' && $request->method() === 'POST') {
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer isolated-internal-token'));
            $this->assertTrue($request['anchor_on_blockchain']);
            $this->assertFalse($request['generate_ai_summary']);
            $this->assertSame(hash_hmac('sha256', $request->header('X-Audit-Timestamp')[0].'.'.$request->body(), 'isolated-hmac'), $request->header('X-Audit-Signature')[0]);
            $uuid = $request['request_id'];
            $this->submissions[] = $uuid;
            if ($this->duringSubmission !== null) {
                ($this->duringSubmission)($uuid);
            }
            if ($this->submissionDown) {
                return $this->response([], 503);
            }
            if (isset($this->remote[$uuid])) {
                return $this->response(['request_id' => $uuid], 409);
            }
            $id = count($this->remote) + 1;
            $this->remote[$uuid] = ['id' => $id, 'request_id' => $uuid,
                'module' => $request['module'], 'event_type' => $request['event_type'], 'user_id' => $request['actor_user_id'],
                'action_payload' => $request['payload'], 'payload_hash' => hash('sha256', json_encode($request['payload'])),
                'blockchain_tx_hash' => $this->anchored ? 'mock-tx-'.$id : null,
                'blockchain_provider' => 'mock-ledger', 'verification_status' => $this->anchored ? 'verified' : 'failed'];
            if ($this->lostCreationResponse) {
                $this->lostCreationResponse = false;
                throw new ConnectionException('Isolated response lost after provider committed.');
            }

            return $this->response($this->remote[$uuid], 201);
        }
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer isolated-admin-token'));
        if ($path === '/api/audit-logs' && $request->method() === 'GET') {
            return $this->response(['items' => array_values(array_filter($this->remote, fn ($log) => $log['request_id'] === $request['search']))]);
        }
        preg_match('~/api/audit-logs/(\d+)(?:/(verify|anchor))?$~', $path, $matches);
        $id = (int) ($matches[1] ?? 0);
        $uuid = array_search($id, array_column($this->remote, 'id', 'request_id'), true);
        $this->assertNotFalse($uuid, 'Unknown provider log requested.');
        $log = $this->remote[$uuid];
        if (($matches[2] ?? '') === 'anchor') {
            if ($this->anchorDown) {
                return $this->response([], 503);
            }
            $this->remote[$uuid]['blockchain_tx_hash'] = 'mock-tx-'.$id;
            $this->remote[$uuid]['verification_status'] = 'verified';

            return $this->response($this->remote[$uuid]);
        }
        if (($matches[2] ?? '') === 'verify') {
            $event = AttendanceRecordChange::where('event_id', $uuid)->firstOrFail();
            $this->assertSame('delivered', $event->audit_delivery_status);
            $this->assertNotSame('verified', $event->audit_verification_status, 'Creation acknowledgement cannot count as proof.');
            if ($this->verificationDown) {
                return $this->response([], 503);
            }
            $proof = ['is_valid' => ! $this->invalidProof, 'audit_log' => $log,
                'verification' => ['id' => 1000 + $id, 'log_id' => $id,
                    'request_id' => $uuid.'-verify', 'computed_hash' => $log['payload_hash'],
                    'blockchain_hash' => $log['blockchain_tx_hash'], 'previous_hash_valid' => true,
                    'blockchain_match' => ! $this->invalidProof, 'is_valid' => ! $this->invalidProof,
                    'provider' => 'mock-ledger', 'verified_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z')]];
            if ($this->alterProof !== null) {
                $proof = ($this->alterProof)($proof);
            }

            return $this->response($proof);
        }

        return $this->response($log);
    }

    private function response(array $data, int $status = 200)
    {
        return Http::response(['status' => $status, 'timestamp' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'), 'data' => $data], $status);
    }

    private function secondStudent(): User
    {
        $user = $this->user('student');
        $id = $this->row('students', ['user_id' => $user->id, 'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'M2SECOND']);
        $this->row('student_group', ['student_id' => $id, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);

        return $user;
    }

    public static function operations(): array
    {
        return array_map(fn ($v) => [$v], ['qr', 'session_qr', 'manual', 'correction', 'cancel',
            'verify', 'bulk_verify', 'close', 'manual_finalise', 'scheduled_close', 'leave_reconciliation', 'duplicate_ip']);
    }

    #[DataProvider('operations')]
    public function test_each_real_attendance_workflow_submits_and_verifies_its_distinct_events(string $operation): void
    {
        $life = app(AttendanceLifecycleService::class);
        $second = in_array($operation, ['manual_finalise', 'duplicate_ip']) ? $this->secondStudent() : null;
        $window = $operation === 'manual_finalise' ? null : $this->open();
        if (in_array($operation, ['correction', 'cancel', 'verify', 'bulk_verify', 'manual_finalise'])) {
            $life->manual($this->tutor, $this->session, $this->student->student->id, 'present', 'Isolated initial attendance.');
            $window = AttendanceWindow::where('class_session_id', $this->session->id)->firstOrFail();
        }
        if (in_array($operation, ['verify', 'bulk_verify', 'leave_reconciliation'])) {
            CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
            $life->close($this->tutor, $this->session, 'Isolated initial closure.');
        }
        if ($operation === 'leave_reconciliation') {
            LeaveRequest::create(['reference_code' => (string) Str::uuid(), 'student_id' => $this->student->student->id,
                'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => '2026-12-06',
                'end_date' => '2026-12-06', 'total_days' => 1, 'reason' => 'Isolated leave.', 'status' => 'approved']);
        }
        $credentials = in_array($operation, ['qr', 'session_qr', 'duplicate_ip'])
            ? $life->credentials($this->tutor, $this->session) : null;
        if ($operation === 'duplicate_ip') {
            $this->actingAs($this->student)->postJson('/api/attendance/check-ins', ['method' => 'qr', 'credential' => $credentials['qr']['token']], $this->mobileHeaders())->assertCreated();
        }
        $lastId = AttendanceRecordChange::max('id');
        $record = $window->records()->where('student_id', $this->student->student->id)->firstOrFail();
        $this->enable();
        $this->actingAs($this->tutor);
        $sessionUrl = '/api/attendance/sessions/'.$this->session->id;
        match ($operation) {
            'qr', 'session_qr' => $this->actingAs($this->student)->postJson($operation === 'qr' ? '/api/attendance/check-ins' : $sessionUrl.'/check-ins',
                ['method' => 'qr', 'credential' => $credentials['qr']['token']], $this->mobileHeaders())->assertCreated(),
            'duplicate_ip' => $this->actingAs($second)->postJson('/api/attendance/check-ins', ['method' => 'qr', 'credential' => $credentials['qr']['token']], $this->mobileHeaders())->assertCreated(),
            'manual' => $this->postJson($sessionUrl.'/manual-records', ['student_id' => $this->student->student->id, 'outcome' => 'late', 'reason' => 'Manual attendance reason.'])->assertCreated(),
            'correction' => $this->patchJson('/api/attendance/records/'.$record->id, ['outcome' => 'absent', 'reason' => 'Correct recorded attendance.', 'version' => $record->version])->assertOk(),
            'cancel' => $this->postJson('/api/attendance/records/'.$record->id.'/cancel', ['reason' => 'Cancel recorded attendance.', 'version' => $record->version])->assertOk(),
            'verify' => $this->postJson('/api/attendance/records/'.$record->id.'/verify')->assertOk(),
            'bulk_verify' => $this->postJson($sessionUrl.'/verify')->assertOk(),
            'close' => $this->postJson($sessionUrl.'/close', ['reason' => 'Class attendance closed.'])->assertOk(),
            'manual_finalise' => $this->finaliseManual($sessionUrl),
            'scheduled_close' => $this->scheduledClose($life),
            'leave_reconciliation' => $this->assertSame(1, app(AttendanceLeaveService::class)->reconcile()),
        };
        $events = AttendanceRecordChange::where('id', '>', $lastId)->get();
        $this->assertNotEmpty($events);
        $this->assertCount($events->count(), $this->submissions);
        foreach ($events as $event) {
            $this->assertSame('verified', $event->blockchain_status, $event->event_type);
            $this->assertNotNull($event->audit_submitted_at);
            $this->assertNotNull($event->audit_verified_at);
            $this->assertTrue($event->audit_receipt['is_valid']);
            $log = $this->remote[$event->event_id];
            $this->assertSame($event->before_values, $log['action_payload']['before_values']);
            $this->assertSame($event->after_values, $log['action_payload']['after_values']);
        }
        $history = $this->actingAs($this->tutor)->getJson($sessionUrl.'/changes')->assertOk();
        $this->assertContains('verified', array_column(array_column($history->json('data.changes'), 'blockchain_audit'), 'status'));
    }

    private function finaliseManual(string $url): void
    {
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $this->postJson($url.'/finalize', ['reason' => 'Finalise manual attendance.'])->assertOk();
    }

    private function scheduledClose(AttendanceLifecycleService $life): void
    {
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $this->assertSame(1, $life->finalizeExpired()['finalized']);
    }

    public function test_initial_roster_creation_and_opening_are_audited_after_commit(): void
    {
        $this->enable();
        $window = $this->open();
        $this->assertSame(1, $window->records()->count());
        $this->assertCount(2, $this->submissions);
        $this->assertSame(2, AttendanceRecordChange::where('audit_verification_status', 'verified')->count());
    }

    public function test_rollback_and_nested_savepoint_rollback_never_submit(): void
    {
        $window = $this->open();
        $before = AttendanceRecordChange::count();
        $this->enable();
        DB::beginTransaction();
        app(AttendanceLifecycleService::class)->manual($this->tutor, $this->session, $this->student->student->id, 'present', 'Rollback attendance fixture.');
        Http::assertNothingSent();
        DB::rollBack();
        $this->assertSame($before, AttendanceRecordChange::count());
        $this->assertNull($window->records()->first()->outcome);
        DB::beginTransaction();
        DB::beginTransaction();
        app(AttendanceHistory::class)->record($window, null, $this->tutor, 'attendance.reviewed', null, ['state' => 'open']);
        DB::rollBack();
        DB::commit();
        Http::assertNothingSent();
    }

    private function manualChange(): AttendanceRecordChange
    {
        $this->open();
        $this->enable();
        app(AttendanceLifecycleService::class)->manual($this->tutor, $this->session, $this->student->student->id, 'present', 'Actual isolated change.');

        return AttendanceRecordChange::where('event_type', 'attendance.manually_recorded')->firstOrFail();
    }

    private function retry(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addHours(2));
        $this->artisan('attendance:deliver-audits')->assertSuccessful();
    }

    public function test_submission_failure_preserves_change_and_retry_event_then_recovers(): void
    {
        $this->submissionDown = true;
        $event = $this->manualChange();
        $this->assertSame('present', $event->record->outcome->value);
        $this->assertSame('retry_pending', $event->blockchain_status);
        $this->assertNull($event->audit_log_id);
        $this->assertSame('pending', $event->audit_verification_status);
        $this->submissionDown = false;
        $this->retry();
        $this->assertSame('verified', $event->fresh()->blockchain_status);
        $this->assertSame(2, $event->fresh()->attempts);
    }

    public function test_retry_after_lost_creation_response_recovers_exact_uuid_without_duplicate_log(): void
    {
        $this->lostCreationResponse = true;
        $event = $this->manualChange();
        $this->assertNull($event->audit_log_id);
        $this->assertArrayHasKey($event->event_id, $this->remote);
        $this->retry();
        $this->assertSame('verified', $event->fresh()->blockchain_status);
        $this->assertSame(2, count(array_filter($this->submissions, fn ($id) => $id === $event->event_id)));
        $this->assertCount(1, array_filter($this->remote, fn ($log) => $log['request_id'] === $event->event_id));
    }

    public function test_verification_outage_keeps_submitted_reference_and_retries_without_recreating(): void
    {
        $this->verificationDown = true;
        $event = $this->manualChange();
        $this->assertSame('delivered', $event->audit_delivery_status);
        $this->assertNotNull($event->audit_log_id);
        $this->assertNull($event->audit_verified_at);
        $this->verificationDown = false;
        $this->retry();
        $this->assertSame('verified', $event->fresh()->blockchain_status);
        $this->assertSame(1, count(array_filter($this->submissions, fn ($id) => $id === $event->event_id)));
    }

    public static function invalidReceipts(): array
    {
        return [['is_valid'], ['log_id'], ['computed_hash'], ['blockchain_hash'], ['request_id'], ['previous_hash_valid'], ['blockchain_match'], ['provider'], ['verified_at'], ['changed_payload'], ['changed_event'], ['changed_hash']];
    }

    #[DataProvider('invalidReceipts')]
    public function test_http_200_without_correlated_valid_proof_never_marks_verified(string $field): void
    {
        $this->alterProof = function ($proof) use ($field) {
            if (str_starts_with($field, 'changed_')) {
                match ($field) {
                    'changed_payload' => $proof['audit_log']['action_payload']['after_values']['outcome'] = 'absent',
                    'changed_event' => $proof['audit_log']['request_id'] = (string) Str::uuid(),
                    'changed_hash' => $proof['audit_log']['payload_hash'] = str_repeat('f', 64),
                };

                return $proof;
            }
            $proof['verification'][$field] = match ($field) {
                'is_valid', 'previous_hash_valid', 'blockchain_match' => false,
                'log_id' => 999999,
                default => 'invalid',
            };

            return $proof;
        };
        $event = $this->manualChange();
        $this->assertSame('failed', $event->audit_verification_status);
        $this->assertNull($event->audit_verified_at);
        $this->assertNull($event->audit_receipt);
    }

    public function test_m6_create_claim_of_verified_is_not_a_receipt_and_false_proof_is_rejected(): void
    {
        $this->invalidProof = true;
        $event = $this->manualChange();
        $this->assertSame('verified', $this->remote[$event->event_id]['verification_status']);
        $this->assertSame('failed', $event->audit_verification_status);
        $this->assertNull($event->audit_verified_at);
    }

    public function test_anchor_failure_retries_same_log_and_then_verifies_receipt(): void
    {
        $this->anchored = false;
        $this->anchorDown = true;
        $event = $this->manualChange();
        $logId = $event->audit_log_id;
        $this->assertNotNull($logId);
        $this->assertSame('retry_pending', $event->blockchain_status);
        $this->anchorDown = false;
        $this->retry();
        $this->assertSame($logId, $event->fresh()->audit_log_id);
        $this->assertSame('verified', $event->fresh()->blockchain_status);
        $this->assertNotNull($event->fresh()->audit_tx_hash);
    }

    public function test_overlapping_worker_and_repeated_business_request_do_not_duplicate_events(): void
    {
        $this->duringSubmission = function ($uuid) {
            $event = AttendanceRecordChange::where('event_id', $uuid)->firstOrFail();
            $this->assertSame('deferred', app(AttendanceAuditDeliveryService::class)->deliver($event));
        };
        $event = $this->manualChange();
        $this->assertSame('deferred', app(AttendanceAuditDeliveryService::class)->deliver($event));
        $count = AttendanceRecordChange::count();
        $this->actingAs($this->tutor)->postJson('/api/attendance/sessions/'.$this->session->id.'/manual-records',
            ['student_id' => $this->student->student->id, 'outcome' => 'present', 'reason' => 'Repeated manual attendance.'])->assertStatus(409);
        $this->assertSame($count, AttendanceRecordChange::count());
        $this->assertCount(1, $this->submissions);
    }

    public function test_distinct_changes_preserve_separate_before_and_after_payloads(): void
    {
        $first = $this->manualChange();
        $r = $first->record;
        app(AttendanceLifecycleService::class)->correct($this->tutor, $r, 'absent', 'Correct attendance fixture.', $r->version);
        $second = AttendanceRecordChange::where('event_type', 'attendance.corrected')->firstOrFail();
        $this->assertNotSame($first->event_id, $second->event_id);
        $this->assertCount(2, $this->submissions);
        $this->assertSame('present', $this->remote[$second->event_id]['action_payload']['before_values']['outcome']);
        $this->assertSame('absent', $this->remote[$second->event_id]['action_payload']['after_values']['outcome']);
        $this->assertSame('verified', $second->blockchain_status);
    }

    public function test_missing_management_credential_is_recoverable_without_weakening_m6_permissions(): void
    {
        config(['attendance.audit_management_token' => null]);
        $event = $this->manualChange();
        $this->assertNotNull($event->audit_log_id);
        $this->assertSame('retry_pending', $event->blockchain_status);
        config(['attendance.audit_management_token' => 'isolated-admin-token']);
        $this->retry();
        $this->assertSame('verified', $event->fresh()->blockchain_status);
    }

    public function test_delivery_recovers_after_more_than_three_failed_attempts(): void
    {
        $this->submissionDown = true;
        $event = $this->manualChange();
        for ($i = 0; $i < 4; $i++) {
            CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addHours(2));
            $this->assertSame('failed', app(AttendanceAuditDeliveryService::class)->deliver($event->fresh()));
        }
        $this->assertSame(5, $event->fresh()->attempts);
        $this->submissionDown = false;
        $this->retry();
        $this->assertSame('verified', $event->fresh()->blockchain_status);
        $this->assertSame(6, $event->fresh()->attempts);
    }

    public function test_expired_worker_lease_is_reclaimed_and_stale_worker_cannot_overwrite_proof(): void
    {
        $this->submissionDown = true;
        $event = $this->manualChange();
        $event->forceFill(['audit_lease_token' => (string) Str::uuid(),
            'next_attempt_at' => CarbonImmutable::now('UTC')->subSecond()])->save();
        $this->submissionDown = false;
        $this->duringSubmission = function ($uuid) {
            $this->duringSubmission = null;
            // Simulate a paused worker outliving its lease; the next worker verifies the event.
            AttendanceRecordChange::where('event_id', $uuid)->update([
                'next_attempt_at' => CarbonImmutable::now('UTC')->subSecond(),
            ]);
            $this->assertSame('verified', app(AttendanceAuditDeliveryService::class)
                ->deliver(AttendanceRecordChange::where('event_id', $uuid)->firstOrFail()));
        };
        $this->assertSame('deferred', app(AttendanceAuditDeliveryService::class)->deliver($event->fresh()));
        $this->assertSame('verified', $event->fresh()->blockchain_status);
        $this->assertNull($event->fresh()->audit_lease_token);
        $this->assertCount(1, $this->remote);
    }

    public function test_synthetic_events_do_not_starve_real_events_in_retry_batch(): void
    {
        $window = $this->open();
        app(AttendanceHistory::class)->record($window, null, $this->tutor,
            'attendance.demo.checked_in', null, ['demo' => ['synthetic' => true]]);
        $baseline = AttendanceRecordChange::max('id');
        $this->enable();
        $this->submissionDown = true;
        app(AttendanceLifecycleService::class)->manual($this->tutor, $this->session,
            $this->student->student->id, 'present', 'Retry batching fixture.');
        AttendanceRecordChange::where('id', '<=', $baseline)->where('event_type', 'not like', 'attendance.demo.%')
            ->update(['audit_verification_status' => 'verified']);
        $this->submissionDown = false;
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addHours(2));
        $this->artisan('attendance:deliver-audits', ['--limit' => 1])->assertSuccessful();
        $this->assertSame('verified', AttendanceRecordChange::where('id', '>', $baseline)->firstOrFail()->blockchain_status);
        $this->assertSame(0, AttendanceRecordChange::where('event_type', 'attendance.demo.checked_in')->firstOrFail()->attempts);
    }
}

