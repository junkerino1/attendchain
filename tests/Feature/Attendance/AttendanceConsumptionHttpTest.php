<?php

/** Author: LIM SHEREEN (2509846) | Isolated policy HTTP; blockchain requests are always mocked. */

namespace Tests\Feature\Attendance;

use App\Models\AnalyticsAlertPolicy;
use App\Models\AttendanceRecordChange;
use App\Services\Attendance\AttendanceAuditDeliveryService;
use App\Services\Attendance\AttendanceAuditHttpClient;
use App\Services\Attendance\AttendancePolicyHttpProxy;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Attendance\AttendanceService;
use App\Services\Integration\Gateways\CompositeAnalyticsPolicyGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

class AttendanceConsumptionHttpTest extends AttendanceTestCase
{
    private string $databaseFile;

    private array $files = [];

    private $provider = null;

    protected function configureDatabase(): void
    {
        $this->databaseFile = tempnam(sys_get_temp_dir(), 'm2-consume-');
        $this->files[] = $this->databaseFile;
        config(['database.default' => 'm2_test', 'database.connections.m2_test' => [
            'driver' => 'sqlite', 'database' => $this->databaseFile, 'foreign_key_constraints' => true,
        ]]);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->provider)) {
            proc_terminate($this->provider);
            proc_close($this->provider);
        }
        parent::tearDown();
        foreach ($this->files as $path) {
            if (str_starts_with($path, sys_get_temp_dir().DIRECTORY_SEPARATOR.'m2-consume-') && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_actual_policy_http_and_mocked_verified_audit_consumption(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame($this->databaseFile, DB::connection()->getDatabaseName());
        AnalyticsAlertPolicy::create(['academic_term_id' => $this->termId,
            'min_attendance_percentage' => 87, 'late_warning_threshold' => 3, 'alert_cooldown_days' => 7, 'is_active' => true]);
        DB::commit();
        $this->open();
        $event = AttendanceRecordChange::where('event_type', 'attendance.opened')->firstOrFail();
        CarbonImmutable::setTestNow();
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $token = bin2hex(random_bytes(24));
        $hmac = bin2hex(random_bytes(24));
        $stdout = $this->databaseFile.'.stdout';
        $stderr = $this->databaseFile.'.stderr';
        $this->files = array_merge($this->files, [$stdout, $stderr]);
        $environment = array_merge(getenv(), ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false',
            'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->databaseFile,
            'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'LOG_CHANNEL' => 'stderr',
            'ATTENDCHAIN_INTEGRATION_MODE' => 'stub', 'M2_POLICY_HTTP_ENABLED' => 'false',
            'ATTENDCHAIN_INTERNAL_API_TOKEN' => $token, 'ATTENDCHAIN_AUDIT_HMAC_SECRET' => $hmac,
            'ATTENDCHAIN_STRICT_IFA_TRACKING' => 'true']);
        $this->provider = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port,
            base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
            [0 => ['pipe', 'r'], 1 => ['file', $stdout, 'a'], 2 => ['file', $stderr, 'a']], $pipes, public_path(), $environment);
        $this->assertTrue(is_resource($this->provider));
        fclose($pipes[0]);
        $ready = false;
        for ($i = 0; $i < 40; $i++) {
            $probe = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($probe) {
                fclose($probe);
                $ready = true;
                break;
            }
            usleep(100000);
        }
        $this->assertTrue($ready);
        config(['attendance.policy_http_enabled' => true, 'attendchain.integration.modules.analytics.enabled' => false,
            'attendchain.integration.modules.analytics.base_url' => 'http://127.0.0.1:'.$port,
            'attendchain.integration.internal_api_token' => $token, 'audit_user.security.hmac_secret' => $hmac,
            'attendance.audit_api_url' => 'http://127.0.0.1:'.$port.'/api/audit-logs',
            'attendance.audit_delivery_enabled' => true, 'audit_user.auto_audit.enabled' => false]);
        $responses = [];
        Event::listen(ResponseReceived::class, function ($e) use (&$responses): void {
            $responses[] = ['status' => $e->response->status(), 'path' => parse_url($e->request->url(), PHP_URL_PATH),
                'timestamp' => $e->response->json('timestamp') ?? $e->response->json('meta.timestamp')];
        });
        $policyGateway = new CompositeAnalyticsPolicyGateway(app(AttendancePolicyHttpProxy::class));
        $reports = new AttendanceReportingService(app(AttendanceService::class), $policyGateway);
        $overview = $reports->studentOverview($this->student, ['academic_term_id' => $this->termId]);
        $this->assertSame('module4_api', $policyGateway->sourceName());
        $this->assertSame(87.0, $overview['overall']['threshold']);
        $this->assertFalse(config('attendchain.integration.modules.analytics.enabled'));
        config(['attendance.audit_management_token' => 'isolated-admin-token']);
        $log = ['id' => 73, 'request_id' => $event->event_id, 'module' => 'module2',
            'event_type' => $event->event_type, 'user_id' => $event->actor_user_id,
            'action_payload' => app(AttendanceAuditHttpClient::class)->payload($event),
            'payload_hash' => str_repeat('a', 64), 'blockchain_tx_hash' => 'mock-tx-73',
            'blockchain_provider' => 'mock', 'verification_status' => 'verified'];
        Http::fake(['http://127.0.0.1:'.$port.'/api/audit-logs*' => function ($request) use ($log, $event) {
            $verify = str_ends_with($request->url(), '/verify');
            $status = $verify || $request->method() === 'GET' ? 200 : 201;
            $data = $verify ? ['is_valid' => true, 'audit_log' => $log, 'verification' => [
                'id' => 12, 'log_id' => 73, 'request_id' => $event->event_id.'-verify',
                'computed_hash' => str_repeat('a', 64), 'blockchain_hash' => 'mock-tx-73',
                'is_valid' => true, 'previous_hash_valid' => true, 'blockchain_match' => true,
                'provider' => 'mock', 'verified_at' => '2026-12-06T02:00:00Z',
            ]] : $log;

            return Http::response(['status' => $status, 'timestamp' => '2026-12-06T02:00:00Z', 'data' => $data], $status);
        }]);
        $this->assertSame('verified', app(AttendanceAuditDeliveryService::class)->deliver($event));
        $this->assertSame('verified', $event->fresh()->blockchain_status);
        $this->assertSame('mock-tx-73', $event->fresh()->audit_tx_hash);
        $this->assertSame('accepted', app(AttendanceAuditHttpClient::class)->send($event->fresh())['result']);
        // Diagnose the current M3 internal-service contract in isolation, never against shared records.
        $quotas = DB::table('leave_quotas')->count();
        $leave = Http::acceptJson()->withToken($token)->get('http://127.0.0.1:'.$port.'/api/leaves/student/'.$this->student->student->id,
            ['academic_term_id' => $this->termId]);
        $this->assertSame(403, $leave->status());
        $this->assertSame($quotas, DB::table('leave_quotas')->count());
        fwrite(STDOUT, "\nIsolated provider HTTP: M4=200, M3 internal service=403; M6 submission and verification mocked.\n");
    }
}
