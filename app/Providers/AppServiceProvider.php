<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Registers gateway interface bindings, Strategy Pattern AnalyticsContext,
 *              and authorization policies for Modules 4 and 5.
 */

namespace App\Providers;

use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\Contracts\Integration\LeaveDataGatewayInterface;
use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\AnalyticsAlertPolicy;
use App\Models\ClassReplacementRequest;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Policies\AnalyticsPolicy;
use App\Policies\ClassReplacementRequestPolicy;
use App\Policies\LeaveQuotaPolicy;
use App\Policies\LeaveRequestPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\ParentStudentPolicy;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Analytics\Strategies\LeaveReplacementTrendStrategy;
use App\Services\Analytics\Strategies\LowAttendanceRiskStrategy;
use App\Services\Analytics\Strategies\TurnUpRateStrategy;
use App\Services\Integration\Gateways\CompositeAttendanceDataGateway;
use App\Services\Integration\Gateways\CompositeLeaveDataGateway;
use App\Services\Integration\Gateways\CompositeUserAccessGateway;
use App\Services\Integration\Gateways\EloquentAcademicStructureGateway;
use Illuminate\Support\Facades\Gate;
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
            UserAccessGatewayInterface::class,
            CompositeUserAccessGateway::class
        );

        $this->app->bind(AnalyticsContext::class, function ($app): AnalyticsContext {
            return new AnalyticsContext([
                $app->make(TurnUpRateStrategy::class),
                $app->make(LowAttendanceRiskStrategy::class),
                $app->make(LeaveReplacementTrendStrategy::class),
            ]);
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
    }
}
