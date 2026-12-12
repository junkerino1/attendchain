<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Providers;

use App\Contracts\Integration\AnalyticsPolicyGatewayInterface;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\AttendanceWindowPolicy;
use App\Services\Attendance\AttendanceCheckInGuard;
use App\Services\Attendance\AttendancePolicyHttpProxy;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Integration\Gateways\CompositeAnalyticsPolicyGateway;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AttendanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AttendanceCheckInGuard::class);
        // A contextual instance keeps M2's HTTP opt-in independent of M4/M5 shared flags.
        $this->app->when(AttendanceReportingService::class)
            ->needs(AnalyticsPolicyGatewayInterface::class)
            ->give(fn ($app) => new CompositeAnalyticsPolicyGateway(
                $app->make(AttendancePolicyHttpProxy::class)));

    }

    public function boot(): void
    {
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            if (config('attendance.audit_delivery_enabled', true)
                && str_starts_with((string) $event->route->getName(), 'attendance.')) {
                // M2's per-change outbox owns these routes. Suppress the coarser M6 per-request
                // middleware without changing M6 or disabling audit for any other module.
                $event->request->attributes->set('attendchain_audit_recorded', true);
            }
        });
        // Laravel renders routing exceptions inside its pipeline; register a narrowly scoped M2 boundary.
        $handler = $this->app->make(ExceptionHandler::class);
        $isStorageFailure = static fn (\Throwable $exception): bool => $exception instanceof QueryException
            || $exception instanceof DecryptException;
        $handler->renderable(function (\Throwable $exception, Request $request) use ($isStorageFailure) {
            if ($request->routeIs('attendance.*') && $isStorageFailure($exception)) {
                return response()->json(['message' => 'Attendance storage is temporarily unavailable. Please retry safely.',
                    'error_code' => 'attendance_storage_unavailable'], 503);
            }

            return null;
        });
        $handler->reportable(function (\Throwable $exception) use ($isStorageFailure) {
            if (request()->routeIs('attendance.*') && $isStorageFailure($exception)) {
                Log::warning('M2 attendance storage failure.', ['type' => class_basename($exception)]);

                return false;
            }

            return null;
        });
        Gate::policy(AttendanceWindow::class, AttendanceWindowPolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('attendance:finalize-expired')->everyMinute()->withoutOverlapping();
            $schedule->command('attendance:reconcile-leave')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('attendance:deliver-audits')->everyMinute()->withoutOverlapping();
        });
    }
}
