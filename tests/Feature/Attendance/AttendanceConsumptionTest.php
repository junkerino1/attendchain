<?php

/** Author: LIM SHEREEN (2509846) | Isolated M2 policy and audit HTTP consumption regressions. */

namespace Tests\Feature\Attendance;

use App\Contracts\Integration\AnalyticsPolicyGatewayInterface;
use App\Models\AttendanceRecordChange;
use App\Services\Attendance\AttendanceAuditDeliveryService;
use App\Services\Attendance\AttendanceAuditHttpClient;
use App\Services\Attendance\AttendanceHistory;
use App\Services\Attendance\AttendancePolicyHttpProxy;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Attendance\AttendanceService;
use App\Services\Integration\AttendChainApiProxy;
use App\Services\Integration\Gateways\CompositeAnalyticsPolicyGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceConsumptionTest extends AttendanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::commit();
        Http::preventStrayRequests();
        config(['attendance.policy_http_enabled' => true, 'attendchain.integration.modules.analytics.enabled' => false,
            'attendchain.integration.http_retry_times' => 1,
            'attendchain.integration.internal_api_token' => 'isolated-m2-http-token',
            'attendance.audit_api_url' => 'http://127.0.0.1:18046/api/audit-logs',
            'attendance.audit_delivery_enabled' => false, 'audit_user.auto_audit.enabled' => false]);
    }

    private function policy(float $minimum = 91, ?int $term = null): array
    {
        return ['status' => 200, 'success' => true, 'message' => 'OK', 'meta' => ['timestamp' => '2026-12-06T02:00:00Z'],
            'data' => ['status' => 'ok', 'data' => ['policy_id' => 1, 'academic_term_id' => $term ?? $this->termId,
                'min_attendance_percentage' => $minimum, 'late_warning_threshold' => 3, 'alert_cooldown_days' => 7]]];
    }

    public function test_m2_http_opt_in_does_not_enable_m5_and_overview_uses_dynamic_threshold_outside_transaction(): void
    {
        $this->assertFalse(app(AttendChainApiProxy::class)->isModuleHttpEnabled('analytics'));
        $this->assertTrue(app(AttendancePolicyHttpProxy::class)->isModuleHttpEnabled('analytics'));
        $minimum = 91;
        Http::fake(function ($r) use (&$minimum) {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('GET', $r->method());
            $this->assertSame($this->termId, (int) $r['academic_term_id']);
            $this->assertTrue($r->hasHeader('Authorization', 'Bearer isolated-m2-http-token'));
            $this->assertTrue($r->hasHeader('X-Request-Id'));
            $this->assertTrue($r->hasHeader('X-Timestamp'));

            return Http::response($this->policy($minimum));
        });
        $service = app(AttendanceReportingService::class);
        $this->assertSame(91.0, $service->studentOverview($this->student, ['academic_term_id' => $this->termId])['overall']['threshold']);
        $minimum = 72;
        $this->assertSame(72.0, $service->studentOverview($this->student, ['academic_term_id' => $this->termId])['overall']['threshold']);
        $this->assertSame('eloquent_orm', app(AnalyticsPolicyGatewayInterface::class)->sourceName());
        Http::assertSentCount(2);
    }

    public static function failures(): array
    {
        return [[401], [403], [404], [422], [429], [503], ['timeout'], ['json'], ['incomplete']];
    }

    #[DataProvider('failures')]
    public function test_policy_provider_failures_are_explicit_database_fallbacks(int|string $failure): void
    {
        Http::fake(function () use ($failure) {
            if ($failure === 'timeout') {
                throw new ConnectionException('Isolated timeout');
            }

            return is_int($failure) ? Http::response([], $failure) : Http::response($failure === 'json' ? 'invalid' : ['data' => []]);
        });
        $gateway = new CompositeAnalyticsPolicyGateway(app(AttendancePolicyHttpProxy::class));
        $service = new AttendanceReportingService(app(AttendanceService::class), $gateway);
        $this->assertSame(80.0, $service->studentOverview($this->student, [])['overall']['threshold']);
        $this->assertSame('eloquent_orm', $gateway->sourceName());
    }

    public function test_invalid_policy_scope_and_threshold_are_rejected(): void
    {
        foreach ([$this->policy(101), $this->policy(90, $this->termId + 99)] as $data) {
            Http::swap(new Factory);
            Http::fake(fn () => Http::response($data));
            try {
                app(AttendanceReportingService::class)->studentOverview($this->student, []);
                $this->fail('Invalid policy accepted');
            } catch (HttpException $e) {
                $this->assertSame(503, $e->getStatusCode());
            }
        }
    }

    public function test_remote_policy_is_not_requested_inside_an_outer_transaction(): void
    {
        Http::fake();
        DB::beginTransaction();
        try {
            $result = app(AttendanceReportingService::class)->studentOverview($this->student, []);
            $this->assertSame(80.0, $result['overall']['threshold']);
        } finally {
            DB::rollBack();
        }
        Http::assertNothingSent();
    }

    private function event(): AttendanceRecordChange
    {
        $this->open();
        config(['attendance.audit_delivery_enabled' => true]);

        return AttendanceRecordChange::where('event_type', 'attendance.opened')->firstOrFail();
    }

    private function acknowledgement(AttendanceRecordChange $e): array
    {
        return ['status' => 201, 'timestamp' => '2026-12-06T02:00:00Z', 'data' => ['id' => 73,
            'request_id' => $e->event_id, 'module' => 'module2', 'event_type' => $e->event_type,
            'user_id' => $e->actor_user_id, 'action_payload' => app(AttendanceAuditHttpClient::class)->payload($e),
            'payload_hash' => str_repeat('a', 64), 'blockchain_provider' => 'mock',
            'verification_status' => 'verified', 'blockchain_tx_hash' => 'mock-tx-73']];
    }

    public function test_audit_acknowledgement_is_validated_and_delivered_event_is_not_resubmitted(): void
    {
        $e = $this->event();
        config(['attendance.audit_management_token' => 'isolated-management-token']);
        $original = $e->getRawOriginal('after_values');
        Http::fake(function ($r) use ($e) {
            $this->assertSame(0, DB::transactionLevel());
            if (str_ends_with($r->url(), '/verify')) {
                return Http::response(['status' => 200, 'timestamp' => '2026-12-06T02:00:00Z', 'data' => [
                    'is_valid' => true, 'audit_log' => $this->acknowledgement($e)['data'],
                    'verification' => ['id' => 12, 'log_id' => 73, 'request_id' => $e->event_id.'-verify',
                        'computed_hash' => str_repeat('a', 64), 'blockchain_hash' => 'mock-tx-73',
                        'is_valid' => true, 'previous_hash_valid' => true, 'blockchain_match' => true,
                        'provider' => 'mock', 'verified_at' => '2026-12-06T02:00:00Z'],
                ]]);
            }
            $this->assertSame($e->event_id, $r['request_id']);
            $this->assertTrue($r['anchor_on_blockchain']);
            $this->assertFalse($r['generate_ai_summary']);
            $this->assertSame(app(AttendanceAuditHttpClient::class)->payload($e), $r['payload']);

            return Http::response($this->acknowledgement($e), 201);
        });
        $this->assertSame('verified', app(AttendanceAuditDeliveryService::class)->deliver($e));
        $this->assertSame(73, $e->fresh()->audit_log_id);
        $this->assertSame($original, $e->fresh()->getRawOriginal('after_values'));
        $this->assertSame('deferred', app(AttendanceAuditDeliveryService::class)->deliver($e->fresh()));
        Http::assertSentCount(2);
    }

    #[DataProvider('failures')]
    public function test_audit_failure_does_not_mark_delivery_successful(int|string $failure): void
    {
        $e = $this->event();
        Http::fake(function () use ($failure) {
            if ($failure === 'timeout') {
                throw new ConnectionException('Private provider detail');
            }

            return is_int($failure) ? Http::response([], $failure) : Http::response($failure === 'json' ? 'invalid' : ['data' => []], 201);
        });
        $this->assertSame('failed', app(AttendanceAuditDeliveryService::class)->deliver($e));
        $this->assertNull($e->fresh()->audit_log_id);
        $this->assertSame('failed', $e->fresh()->audit_delivery_status);
        $this->assertStringNotContainsString('Private provider detail', $e->fresh()->delivery_error);
    }

    public function test_duplicate_conflict_remains_unresolved_and_retries_use_stable_identifier(): void
    {
        $e = $this->event();
        Http::fake(fn () => Http::response(['data' => ['request_id' => $e->event_id]], 409));
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('failed', app(AttendanceAuditDeliveryService::class)->deliver($e->fresh()));
            CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addMinutes(6));
        }
        $this->assertSame('failed', app(AttendanceAuditDeliveryService::class)->deliver($e->fresh()));
        // Each conflicting POST also looks up the stable event UUID to recover a lost acknowledgement.
        Http::assertSentCount(8);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r['search'] === $e->event_id);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['request_id'] === $e->event_id);
        $this->assertNull($e->fresh()->audit_log_id);
    }

    public function test_audit_blocks_overlap_uncommitted_rolled_back_and_synthetic_events(): void
    {
        $e = $this->event();
        Http::fake();
        config(['audit_user.auto_audit.enabled' => true]);
        $this->assertSame(0, $e->fresh()->attempts);
        config(['audit_user.auto_audit.enabled' => false]);
        DB::beginTransaction();
        try {
            app(AttendanceAuditHttpClient::class)->send($e);
            $this->fail('Uncommitted event submitted');
        } catch (\LogicException) {
            $this->assertTrue(true);
        } finally {
            DB::rollBack();
        }
        DB::beginTransaction();
        $rolledBack = app(AttendanceHistory::class)->record($e->window, null, $this->tutor, 'attendance.verified', null, []);
        DB::rollBack();
        $this->assertSame('event_unavailable', app(AttendanceAuditHttpClient::class)->send($rolledBack)['result']);
        $demo = app(AttendanceHistory::class)->record($e->window, null, $this->tutor, 'attendance.demo.verified', null, ['demo' => ['synthetic' => true]]);
        $this->assertSame('synthetic_disabled', app(AttendanceAuditHttpClient::class)->send($demo)['result']);
        $system = app(AttendanceHistory::class)->record($e->window, null, null, 'attendance.closed', null, []);
        $this->assertSame('unavailable', app(AttendanceAuditHttpClient::class)->send($system)['result']);
        Http::assertNothingSent();
    }
}
