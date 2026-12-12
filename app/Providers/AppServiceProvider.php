<?php

/**
 * Author: Chaw Chun Jia (2509815), Leong Kai Sheng
 * Module: Module 4 & Module 5 Integration + Module 6 & Module 7 (Adapter Bindings, Policies, Rate Limits)
 * Description: Registers gateway interface bindings, Strategy Pattern AnalyticsContext,
 *              Module 6 Adapter Pattern bindings, authorization policies, and API rate limiters.
 */

namespace App\Providers;

use App\Contracts\Audit\AiLogSummarizerInterface;
use App\Contracts\Audit\BlockchainLedgerInterface;
use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AnalyticsPolicyGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\Contracts\Integration\LeaveDataGatewayInterface;
use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\AnalyticsAlertPolicy;
use App\Models\ClassReplacementRequest;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\Log;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\User;
use App\Patterns\Adapter\Ai\GeminiLogSummarizerAdapter;
use App\Patterns\Adapter\Ai\RuleBasedLogSummarizerAdapter;
use App\Patterns\Adapter\Blockchain\EmbeddedHashChainAdapter;
use App\Patterns\Adapter\Blockchain\LocalBlockchainApiAdapter;
use App\Policies\AnalyticsPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\ClassReplacementRequestPolicy;
use App\Policies\LeaveQuotaPolicy;
use App\Policies\LeaveRequestPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\ParentStudentPolicy;
use App\Policies\UserAccountPolicy;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Analytics\Strategies\LeaveReplacementTrendStrategy;
use App\Services\Analytics\Strategies\LowAttendanceRiskStrategy;
use App\Services\Analytics\Strategies\TurnUpRateStrategy;
use App\Services\Integration\Gateways\CompositeAnalyticsPolicyGateway;
use App\Services\Integration\Gateways\CompositeAttendanceDataGateway;
use App\Services\Integration\Gateways\CompositeLeaveDataGateway;
use App\Services\Integration\Gateways\CompositeUserAccessGateway;
use App\Services\Integration\Gateways\EloquentAcademicStructureGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            AcademicStructureGatewayInterface::class,
            EloquentAcademicStructureGateway::class
        );
        $this->app->bind(
            AttendanceDataGatewayInterface::class,
            CompositeAttendanceDataGateway::class
        );
        $this->app->bind(
            LeaveDataGatewayInterface::class,
            CompositeLeaveDataGateway::class
        );
        $this->app->bind(
            AnalyticsPolicyGatewayInterface::class,
            CompositeAnalyticsPolicyGateway::class
        );
        $this->app->bind(
            UserAccessGatewayInterface::class,
            CompositeUserAccessGateway::class
        );

        $this->app->bind(AnalyticsContext::class, function ($app): AnalyticsContext {
            $structureGateway = $app->make(AcademicStructureGatewayInterface::class);
            $attendanceGateway = $app->make(AttendanceDataGatewayInterface::class);
            $leaveGateway = $app->make(LeaveDataGatewayInterface::class);

            return new AnalyticsContext([
                new TurnUpRateStrategy($structureGateway, $attendanceGateway),
                new LowAttendanceRiskStrategy($structureGateway, $attendanceGateway),
                new LeaveReplacementTrendStrategy($leaveGateway),
            ], [$structureGateway, $attendanceGateway]);
        });

        // Module 6 (Leong Kai Sheng): Object Adapter Pattern bindings for Blockchain & AI providers.
        $this->app->bind(BlockchainLedgerInterface::class, function ($app): BlockchainLedgerInterface {
            $driver = strtolower((string) config('audit_user.blockchain.driver', 'embedded'));

            if (in_array($driver, ['http', 'local_api'], true)) {
                return $app->make(LocalBlockchainApiAdapter::class);
            }

            return $app->make(EmbeddedHashChainAdapter::class);
        });

        $this->app->bind(AiLogSummarizerInterface::class, function ($app): AiLogSummarizerInterface {
            $driver = strtolower((string) config('audit_user.ai.driver', 'rule_based'));

            if ($driver === 'gemini') {
                return $app->make(GeminiLogSummarizerAdapter::class);
            }

            return $app->make(RuleBasedLogSummarizerAdapter::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Student::class, ParentStudentPolicy::class);
        Gate::policy(NotificationRecord::class, NotificationPolicy::class);
        Gate::policy(AnalyticsAlertPolicy::class, AnalyticsPolicy::class);
        Gate::policy(LeaveRequest::class, LeaveRequestPolicy::class);
        Gate::policy(LeaveQuota::class, LeaveQuotaPolicy::class);
        Gate::policy(ClassReplacementRequest::class, ClassReplacementRequestPolicy::class);
        Gate::policy(Log::class, AuditLogPolicy::class);
        Gate::policy(User::class, UserAccountPolicy::class);

        $this->registerModule4And5RateLimiters();
        $this->registerModule6And7RateLimiters();
    }

    private function registerModule4And5RateLimiters(): void
    {
        $bucketKey = static function (Request $request): string {
            $bearer = $request->bearerToken();
            if ($bearer !== null && $bearer !== '') {
                return 'tok:'.substr(hash('sha256', $bearer), 0, 16);
            }

            if ($request->user() !== null) {
                return 'user:'.$request->user()->id;
            }

            return 'ip:'.($request->ip() ?? '127.0.0.1');
        };

        RateLimiter::for('module4-analytics-read', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('attendchain.rate_limits.analytics_read', 60))
        )->by('m4-read:'.$bucketKey($request)));

        RateLimiter::for('module4-analytics-write', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('attendchain.rate_limits.analytics_write', 15))
        )->by('m4-write:'.$bucketKey($request)));

        RateLimiter::for('module5-portal-read', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('attendchain.rate_limits.portal_read', 60))
        )->by('m5-read:'.$bucketKey($request)));

        RateLimiter::for('module5-notification-write', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('attendchain.rate_limits.notification_write', 20))
        )->by('m5-write:'.$bucketKey($request)));
    }

    private function registerModule6And7RateLimiters(): void
    {
        $bucketKey = static function (Request $request): string {
            $bearer = $request->bearerToken();
            if ($bearer !== null && $bearer !== '') {
                return 'tok:'.substr(hash('sha256', $bearer), 0, 16);
            }

            if ($request->user() !== null) {
                return 'user:'.$request->user()->id;
            }

            return 'ip:'.($request->ip() ?? '127.0.0.1');
        };

        RateLimiter::for('module6-audit-read', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('audit_user.rate_limits.audit_read', 60))
        )->by('m6-read:'.$bucketKey($request)));

        RateLimiter::for('module6-audit-write', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('audit_user.rate_limits.audit_write', 20))
        )->by('m6-write:'.$bucketKey($request)));

        RateLimiter::for('module6-audit-verify', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('audit_user.rate_limits.audit_verify', 15))
        )->by('m6-verify:'.$bucketKey($request)));

        RateLimiter::for('module7-user-read', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('audit_user.rate_limits.user_read', 60))
        )->by('m7-read:'.$bucketKey($request)));

        RateLimiter::for('module7-user-write', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('audit_user.rate_limits.user_write', 15))
        )->by('m7-write:'.$bucketKey($request)));

        RateLimiter::for('module7-parent-invite', static fn (Request $request) => Limit::perMinute(
            max(1, (int) config('audit_user.rate_limits.parent_invite', 10))
        )->by('m7-invite:'.$bucketKey($request)));
    }
}
