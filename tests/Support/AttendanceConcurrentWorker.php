<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Isolated MariaDB concurrency test worker; not an application endpoint. */
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCheckInGuard;
use App\Services\Attendance\AttendanceCheckInResolver;
use App\Services\Attendance\AttendanceLifecycleService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\AttendanceMySqlTestGuard;

try {
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $payload = json_decode((string) getenv('M2_CONCURRENCY_PAYLOAD'), true, flags: JSON_THROW_ON_ERROR);
    $settings = config('attendance.mysql_test');
    $connection = AttendanceMySqlTestGuard::connection($settings, [env('M2_SHARED_MYSQL_DATABASE')]);
    config(['database.default' => 'm2_test', 'database.connections.m2_test' => $connection,
        'app.key' => getenv('M2_CONCURRENCY_APP_KEY'),
        'attendance.qr_jwt_secret' => getenv('M2_CONCURRENCY_QR_JWT_SECRET') ?: config('attendance.qr_jwt_secret'),
        'cache.default' => 'array',
        'attendance.academic_time_semantics' => 'malaysia_wall_clock', 'app.debug' => false]);
    AttendanceMySqlTestGuard::assertLocalServer((string) DB::selectOne('SELECT @@hostname AS h')->h, (string) gethostname());
    $actor = User::findOrFail($payload['actor_id']);
    if (! str_starts_with($actor->name, 'M2 ')) {
        throw new RuntimeException('Fixture identity required.');
    }
    CarbonImmutable::setTestNow(CarbonImmutable::parse($payload['now'], 'UTC'));
    $session = ClassSession::findOrFail($payload['session_id']);
    echo "READY\n";
    flush();
    $service = app(AttendanceLifecycleService::class);
    match ($payload['operation']) {
        'central-qr' => app(AttendanceCheckInResolver::class)->submit($actor, 'qr', $payload['credential']),
        'central-pin' => app(AttendanceCheckInResolver::class)->submit($actor, 'pin', $payload['credential']),
        'collide' => app(AttendanceCheckInGuard::class)->credentials(function () use ($payload) {
            $window = AttendanceWindow::where('class_session_id', $payload['session_id'])->lockForUpdate()->firstOrFail();
            $window->forceFill(['pin_hash' => Hash::make($payload['credential']), 'pin_ciphertext' => $payload['credential']])->save();
        }),
        'check-in' => $service->checkIn($actor, $session, 'qr', $payload['credential']),
        'close' => $service->close($actor, $session, 'Concurrent isolated test closure.'),
        'regenerate' => $service->credentials($actor, $session, true),
        default => throw new RuntimeException('Unknown test operation.'),
    };
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $exception) {
    echo json_encode(['status' => $exception->getStatusCode()]);
} catch (Throwable) {
    echo json_encode(['status' => 500]);
    exit(1);
}
