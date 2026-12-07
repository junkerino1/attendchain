<?php

use App\Services\Analytics\AnalyticsReportService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\HttpKernel\Exception\HttpException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// Trusted local provisioning until the Google sign-in flow issues API tokens.
Artisan::command('api:issue-token {user_id}', function () {
    $user = \App\Models\User::findOrFail($this->argument('user_id'));
    if ($user->status !== \App\Enums\UserStatus::Active || $user->role === null) {
        $this->error('Activate the user and assign a role first.');

        return 1;
    }
    $token = bin2hex(random_bytes(32));
    $user->forceFill(['api_token_hash' => hash('sha256', $token)])->save();
    $this->line($token);

    return 0;
});

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 - Scheduled Low-Attendance Alert Check
 */
Artisan::command('attendchain:check-low-attendance {--term= : Optional academic term ID} {--force : Override alert cooldown window}', function (AnalyticsReportService $analyticsService): int {
    $termOption = $this->option('term');
    $termId = ($termOption !== null && $termOption !== '') ? (int) $termOption : null;
    $force = (bool) $this->option('force');

    try {
        $result = $analyticsService->triggerLowAttendanceAlerts(
            academicTermId: $termId,
            force: $force,
            scheduledCheck: true,
        );
    } catch (HttpException $exception) {
        $this->warn('Low-attendance alert check skipped: '.$exception->getMessage());

        return 0;
    }

    $this->info(sprintf(
        'Low-attendance check completed: %d at-risk row(s) evaluated, %d notification(s) created, %d skipped by cooldown.',
        $result['evaluated_at_risk'],
        $result['notifications_created'],
        $result['skipped_cooldown'],
    ));

    return 0;
})->purpose('Evaluate low-attendance students and dispatch cooldown-protected alerts');

Schedule::command('attendchain:check-low-attendance')->dailyAt('08:00');
