<?php

/** Author: LIM SHEREEN (2509846) | Actual provider HTTP on newly created isolated SQLite only. */

namespace Tests\Feature\Attendance;

use App\Models\AnalyticsAlertPolicy;
use App\Models\AttendanceRecordChange;
use App\Models\Log;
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

    public function test_actual_provider_http_policy_and_audit_consumption(): void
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
        $this->assertSame('delivered', app(AttendanceAuditDeliveryService::class)->deliver($event));
        $audit = Log::findOrFail($event->fresh()->audit_log_id);
        $this->assertSame($event->event_id, $audit->request_id);
        $this->assertSame($event->operation_id, $audit->action_payload['operation_id']);
        $this->assertSame($this->tutor->id, $audit->user_id);
        $this->assertSame('unanchored', $audit->verification_status);
        $this->assertNull($audit->blockchain_tx_hash);
        $this->assertNull($audit->ai_provider);
        $this->assertSame('unresolved_duplicate', app(AttendanceAuditHttpClient::class)->send($event->fresh())['result']);
        $this->assertSame(1, Log::count());
        $this->assertSame([200, 201, 409], array_column($responses, 'status'));
        $this->assertNotEmpty($responses[1]['timestamp']);
        // Diagnose the current M3 internal-service contract in isolation, never against shared records.
        $quotas = DB::table('leave_quotas')->count();
        $leave = Http::acceptJson()->withToken($token)->get('http://127.0.0.1:'.$port.'/api/leaves/student/'.$this->student->student->id,
            ['academic_term_id' => $this->termId]);
        $this->assertSame(403, $leave->status());
        $this->assertSame($quotas, DB::table('leave_quotas')->count());
        fwrite(STDOUT, "\nActual isolated provider HTTP: M4=200, M6=201, stable duplicate=409, M3 internal service=403; audit timestamp ".$responses[1]['timestamp']."\n");
    }
}
