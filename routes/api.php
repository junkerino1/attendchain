<?php

/**
 * Author: Chaw Chun Jia (2509815) & Ooi Jun Kang
 * Module: Modules 1, 4 & 5 REST API Routes
 * Description: Combines Module 4/5 v1 API endpoints (analytics, parent portal, notifications)
 *              with Module 1 timetable generation, staffing, and venue endpoints.
 */

use App\Http\Controllers\Api\AlertPolicyApiController;
use App\Http\Controllers\Api\AnalyticsApiController;
use App\Http\Controllers\Api\CourseStaffController;
use App\Http\Controllers\Api\DeleteTimetableDraftController;
use App\Http\Controllers\Api\GenerateTimetableController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\ParentPortalApiController;
use App\Http\Controllers\Api\VenueController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Module 4: Academic Analytics (Faculty Admin + scoped Tutor read access)
    Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin,tutor'])
        ->prefix('analytics')
        ->group(function (): void {
            Route::get('/overview', [AnalyticsApiController::class, 'overview']);
            Route::get('/filters', [AnalyticsApiController::class, 'filters']);
            Route::get('/turn-up-rates', [AnalyticsApiController::class, 'turnUpRates']);
            Route::get('/low-attendance', [AnalyticsApiController::class, 'lowAttendance']);
            Route::get('/leave-replacement-trends', [AnalyticsApiController::class, 'leaveReplacementTrends']);
            Route::get('/export', [AnalyticsApiController::class, 'exportCsv']);
            Route::get('/policies', [AlertPolicyApiController::class, 'index']);
        });

    Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin'])
        ->prefix('analytics')
        ->group(function (): void {
            Route::put('/policies', [AlertPolicyApiController::class, 'upsert']);
            Route::post('/low-attendance/notify', [AnalyticsApiController::class, 'notifyLowAttendance']);
        });

    // Module 5: Parent Portal (Strictly Linked Parents only)
    Route::middleware(['attendchain.api', 'attendchain.role:parent'])
        ->prefix('parent')
        ->group(function (): void {
            Route::get('/students', [ParentPortalApiController::class, 'students']);
            Route::get('/students/{student}/overview', [ParentPortalApiController::class, 'studentOverview']);
        });

    // Module 5: Notifications (User inbox + Admin/Service dispatch & retry)
    Route::middleware(['attendchain.api'])
        ->prefix('notifications')
        ->group(function (): void {
            Route::get('/', [NotificationApiController::class, 'index']);
            Route::post('/read-all', [NotificationApiController::class, 'markAllRead']);
            Route::patch('/{notification}/read', [NotificationApiController::class, 'markRead']);
        });

    Route::middleware(['attendchain.api:allow_internal_service', 'attendchain.role:faculty_admin,internal_service'])
        ->post('/notifications/dispatch', [NotificationApiController::class, 'dispatch']);

    Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin'])
        ->post('/notifications/{notification}/retry', [NotificationApiController::class, 'retry']);
});

// Module 1: Timetable generation, staffing, and venue management APIs
Route::post('/timetables/generate', GenerateTimetableController::class)
    ->middleware('throttle:6,1');

Route::delete('/timetables/drafts/{draft}', DeleteTimetableDraftController::class)
    ->whereNumber('draft')
    ->middleware('throttle:6,1');

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/teacher/eligibility', [CourseStaffController::class, 'listEligibility']);
    Route::post('/teacher/eligibility', [CourseStaffController::class, 'storeEligibility']);
    Route::post('/course/assign', [CourseStaffController::class, 'assignByOfferingCode']);
    Route::post('/class/assign', [CourseStaffController::class, 'assignClass']);
});

Route::middleware('throttle:30,1')->group(function () {
    Route::post('/venue', [VenueController::class, 'store']);
    Route::put('/venue', [VenueController::class, 'update']);
    Route::post('/venue/unavailabilities', [VenueController::class, 'storeUnavailability']);
});
