<?php

/** Author: LIM SHEREEN (2509846) | Real default-startup HTTP workflows on isolated SQLite only. */

namespace Tests\Feature\Attendance;

use App\Models\AnalyticsAlertPolicy;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\LeaveRequest;
use App\Services\ApiJwt;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class AttendanceDefaultHttpWorkflowTest extends AttendanceTestCase
{
    private string $databaseFile;

    private ?Process $server = null;

    protected function configureDatabase(): void
    {
        $this->databaseFile = tempnam(sys_get_temp_dir(), 'm2-default-http-');
        config(['database.default' => 'm2_test', 'database.connections.m2_test' => [
            'driver' => 'sqlite', 'database' => $this->databaseFile, 'foreign_key_constraints' => true,
        ]]);
    }

    protected function tearDown(): void
    {
        $this->server?->stop(2);
        parent::tearDown();
        if (isset($this->databaseFile) && str_starts_with($this->databaseFile, sys_get_temp_dir().DIRECTORY_SEPARATOR.'m2-default-http-')
            && is_file($this->databaseFile)) {
            unlink($this->databaseFile);
        }
    }

    private function port(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    public function test_default_startup_automatically_consumes_m4_in_overview_and_m3_in_normal_closure(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame($this->databaseFile, DB::connection()->getDatabaseName());
        DB::commit();
        $life = app(AttendanceLifecycleService::class);
        foreach (['2026-12-04' => 'present', '2026-12-05' => 'absent'] as $date => $outcome) {
            $session = $this->session->replicate();
            $session->fill(['session_date' => $date, 'starts_at' => $date.' 10:00:00', 'ends_at' => $date.' 12:00:00'])->save();
            CarbonImmutable::setTestNow($date.' 02:00:00 UTC');
            app(AttendanceService::class)->open($this->tutor, $session);
            $life->manual($this->tutor, $session, $this->student->student->id, $outcome, 'Isolated attendance fixture.');
            CarbonImmutable::setTestNow($date.' 04:00:00 UTC');
            $life->close($this->tutor, $session, 'Isolated class completed.');
            $life->verify($this->tutor, $session);
        }
        CarbonImmutable::setTestNow('2026-12-06 02:00:00 UTC');
        $window = $this->open();
        $approved = null;
        foreach (['approved', 'pending', 'rejected'] as $status) {
            $leave = LeaveRequest::create(['reference_code' => (string) Str::uuid(), 'student_id' => $this->student->student->id,
                'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => '2026-12-06',
                'end_date' => '2026-12-06', 'total_days' => 1, 'reason' => 'Isolated default-startup fixture.', 'status' => $status]);
            if ($status === 'approved') {
                $approved = $leave;
            }
        }
        $policy = AnalyticsAlertPolicy::create(['academic_term_id' => $this->termId, 'min_attendance_percentage' => 40,
            'late_warning_threshold' => 3, 'alert_cooldown_days' => 7, 'is_active' => true]);
        CarbonImmutable::setTestNow();
        $mainPort = $this->port();
        do {
            $providerPort = $this->port();
        } while ($providerPort === $mainPort);
        $base = 'http://127.0.0.1:'.$mainPort;
        $providerBase = 'http://127.0.0.1:'.$providerPort;
        // No M2 activation override: the application must use its real enabled defaults.
        $this->server = new Process([PHP_BINARY, base_path('artisan'), 'attendance:serve', '--port='.$mainPort], base_path(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => config('app.url'), 'APP_KEY' => config('app.key'),
            'API_JWT_SECRET' => config('services.api_jwt_secret'), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->databaseFile,
            'DB_URL' => '', 'DATABASE_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'LOG_CHANNEL' => 'stderr',
            'ATTENDCHAIN_INTEGRATION_MODE' => 'stub', 'ATTENDCHAIN_INTERNAL_API_TOKEN' => bin2hex(random_bytes(24)),
            'ATTENDCHAIN_MODULE4_URL' => $providerBase, 'ATTENDCHAIN_MODULE3_URL' => $providerBase,
            'M2_ACADEMIC_TIME_SEMANTICS' => 'malaysia_wall_clock',
            'M2_POLICY_HTTP_ENABLED' => false, 'M2_LEAVE_HTTP_ENABLED' => false,
            'ATTENDCHAIN_AUTO_AUDIT_ENABLED' => 'false',
        ]);
        $this->server->setTimeout(null);
        $this->server->start();
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            if (! $this->server->isRunning()) {
                break;
            }
            if (str_contains($this->server->getOutput(), 'AttendChain ready')) {
                $ready = true;
                break;
            }
            usleep(100000);
        }
        $this->assertTrue($ready, 'The one-command startup must supply main and provider connectivity.');
        $this->assertSame(1, substr_count($this->server->getOutput(), 'M2 provider listener ready'));
        $studentToken = app(ApiJwt::class)->issue($this->student);
        $tutorToken = app(ApiJwt::class)->issue($this->tutor);
        $before = ['quotas' => DB::table('leave_quotas')->count(), 'events' => AttendanceRecordChange::count(),
            'records' => AttendanceRecord::count()];
        $overviewUrl = $base.'/api/attendance/my-overview?academic_term_id='.$this->termId;
        $first = Http::acceptJson()->withToken($studentToken)->timeout(20)->get($overviewUrl);
        $this->assertSame(200, $first->status());
        $this->assertSame(50, $first->json('data.overall.attendance_percentage'));
        $this->assertSame(40, $first->json('data.overall.threshold'));
        $this->assertTrue($first->json('data.overall.meets_requirement'));
        $policy->update(['min_attendance_percentage' => 60]);
        $second = Http::acceptJson()->withToken($studentToken)->timeout(20)->get($overviewUrl);
        $this->assertSame(200, $second->status());
        $this->assertSame(50, $second->json('data.overall.attendance_percentage'));
        $this->assertSame(60, $second->json('data.overall.threshold'));
        $this->assertFalse($second->json('data.overall.meets_requirement'));
        $this->assertSame($before, ['quotas' => DB::table('leave_quotas')->count(), 'events' => AttendanceRecordChange::count(),
            'records' => AttendanceRecord::count()]);
        $closeUrl = $base.'/api/attendance/sessions/'.$this->session->id.'/close';
        $response = Http::acceptJson()->withToken($tutorToken)->timeout(20)->post($closeUrl, ['reason' => 'Normal attendance completion.']);
        $this->assertSame(200, $response->status());
        $record = $window->records()->sole();
        $this->assertSame('excused', $record->outcome->value);
        $this->assertSame($approved->id, $record->leave_request_id);
        $this->assertSame('verified', $record->verification_status->value);
        $this->assertSame('leave', $record->recording_method);
        $events = AttendanceRecordChange::count();
        $repeat = Http::acceptJson()->withToken($tutorToken)->timeout(20)->post($closeUrl, ['reason' => 'Repeated attendance completion.']);
        $this->assertSame(200, $repeat->status());
        $this->assertSame($events, AttendanceRecordChange::count());
        $this->assertSame(['present', 'absent'], AttendanceRecord::where('attendance_window_id', '!=', $window->id)->orderBy('id')->get()->map(fn ($r) => $r->outcome->value)->all());
        usleep(200000);
        $diagnostics = $this->server->getOutput().$this->server->getErrorOutput();
        $this->assertSame(2, substr_count($diagnostics, '"source":"module4_api"'), 'HTTP-required overview must not silently fall back.');
        $this->assertSame(1, substr_count($diagnostics, '"source":"module3_api"'), 'Normal closure must consume HTTP once.');
        $this->assertStringContainsString('/api/analytics/policies/effective', $diagnostics);
        $this->assertStringContainsString('/approved', $diagnostics);
        $this->assertSame(0, DB::table('logs')->count());
        $this->assertSame($before['quotas'], DB::table('leave_quotas')->count());
        fwrite(STDOUT, "\nOne-command default startup HTTP verified: M4 overview 200 (50% attendance; thresholds 40/60 change compliance); tutor closure 200 -> M3 HTTP approved leave -> Excused automatically confirmed; repeat 200 without duplicate events; M6 untouched.\n");
    }
}
