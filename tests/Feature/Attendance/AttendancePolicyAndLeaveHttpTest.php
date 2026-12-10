<?php

/** Author: LIM SHEREEN (2509846) | Actual M4 and M3 HTTP consumption on an isolated file database. */

namespace Tests\Feature\Attendance;

use App\Models\AnalyticsAlertPolicy;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceLeaveService;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendancePolicyHttpProxy;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Attendance\AttendanceService;
use App\Services\Integration\Gateways\CompositeAnalyticsPolicyGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AttendancePolicyAndLeaveHttpTest extends AttendanceTestCase
{
    private string $databaseFile;

    private array $files = [];

    private $provider = null;

    protected function configureDatabase(): void
    {
        $this->databaseFile = tempnam(sys_get_temp_dir(), 'm2-leave-http-');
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
            if (str_starts_with($path, sys_get_temp_dir().DIRECTORY_SEPARATOR.'m2-leave-http-') && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_real_m4_policy_and_m3_approved_leave_are_consumed_without_provider_get_writes(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame($this->databaseFile, DB::connection()->getDatabaseName());
        DB::commit();
        $this->open();
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        app(AttendanceLifecycleService::class)->close($this->tutor, $this->session, 'Isolated completed class.');
        app(AttendanceLifecycleService::class)->verify($this->tutor, $this->session);
        AnalyticsAlertPolicy::create(['academic_term_id' => $this->termId, 'min_attendance_percentage' => 87,
            'late_warning_threshold' => 3, 'alert_cooldown_days' => 7, 'is_active' => true]);
        $approved = null;
        foreach (['approved', 'pending', 'rejected'] as $status) {
            $leave = LeaveRequest::create(['reference_code' => (string) Str::uuid(), 'student_id' => $this->student->student->id,
                'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => '2026-12-06',
                'end_date' => '2026-12-06', 'total_days' => 1, 'reason' => 'Private isolated fixture.', 'status' => $status]);
            if ($status === 'approved') {
                $approved = $leave;
            }
        }
        CarbonImmutable::setTestNow();
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $token = bin2hex(random_bytes(24));
        $stdout = $this->databaseFile.'.stdout';
        $stderr = $this->databaseFile.'.stderr';
        $this->files = array_merge($this->files, [$stdout, $stderr]);
        $environment = array_merge(getenv(), ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false',
            'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->databaseFile,
            'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'LOG_CHANNEL' => 'stderr',
            'ATTENDCHAIN_INTEGRATION_MODE' => 'stub', 'M2_POLICY_HTTP_ENABLED' => 'false',
            'M2_LEAVE_HTTP_ENABLED' => 'false', 'ATTENDCHAIN_INTERNAL_API_TOKEN' => $token]);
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
        config(['attendance.policy_http_enabled' => true, 'attendance.leave_http_enabled' => true,
            'attendchain.integration.modules.analytics.enabled' => false,
            'attendchain.integration.modules.analytics.base_url' => 'http://127.0.0.1:'.$port,
            'attendchain.integration.modules.leave.base_url' => 'http://127.0.0.1:'.$port,
            'attendchain.integration.internal_api_token' => $token]);
        $wire = [];
        Event::listen(ResponseReceived::class, function ($e) use (&$wire): void {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertTrue($e->request->hasHeader('Authorization'));
            $this->assertTrue($e->request->hasHeader('X-Request-Id'));
            $this->assertTrue($e->request->hasHeader('X-Timestamp'));
            $this->assertNotEmpty($e->response->json('meta.timestamp') ?? $e->response->json('timestamp'));
            $wire[] = ['status' => $e->response->status(), 'path' => parse_url($e->request->url(), PHP_URL_PATH)];
        });
        $snapshot = fn () => collect(['leave_requests', 'leave_quotas', 'attendance_windows', 'attendance_records',
            'attendance_record_changes', 'logs'])->mapWithKeys(fn ($t) => [$t => hash('sha256', DB::table($t)->orderBy('id')->get()->toJson())])->all();
        $before = $snapshot();
        $gateway = new CompositeAnalyticsPolicyGateway(app(AttendancePolicyHttpProxy::class));
        $reports = new AttendanceReportingService(app(AttendanceService::class), $gateway);
        $overview = $reports->studentOverview($this->student, ['academic_term_id' => $this->termId]);
        $this->assertSame('module4_api', $gateway->sourceName());
        $this->assertSame(87.0, $overview['overall']['threshold']);
        $this->assertFalse(config('attendchain.integration.modules.analytics.enabled'));
        $id = (string) Str::uuid();
        $response = Http::acceptJson()->withToken($token)->withHeaders(['X-Request-Id' => $id,
            'X-Timestamp' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z')])
            ->get('http://127.0.0.1:'.$port.'/api/leaves/student/'.$this->student->student->id.'/approved',
                ['academic_term_id' => $this->termId]);
        $this->assertSame(200, $response->status());
        $this->assertSame($approved->id, $response->json('data.requests.0.id'));
        $this->assertCount(1, $response->json('data.requests'));
        $this->assertSame($before, $snapshot(), 'Provider GET must not mutate any observed rows.');
        $this->assertSame(1, app(AttendanceLeaveService::class)->reconcile());
        $record = AttendanceRecord::sole();
        $this->assertSame('excused', $record->outcome->value);
        $this->assertSame($approved->id, $record->leave_request_id);
        $this->assertSame('pending', $record->verification_status->value);
        $this->assertNull($record->verified_at);
        $this->assertSame('verified', AttendanceRecordChange::where('event_type', 'attendance.leave_reconciled')->sole()->before_values['verification_status']);
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame([200, 200, 200], array_column($wire, 'status'));
        $this->assertSame(0, DB::table('logs')->count());
        fwrite(STDOUT, "\nActual isolated HTTP: provider http://127.0.0.1:".$port.'; M4 GET 200 -> threshold 87; M3 GET 200 -> approved leave '.$approved->id." -> Excused/Pending; read-only GET fingerprints unchanged; second reconciliation 0.\n");
    }
}
