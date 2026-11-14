<?php

/**
 * Author: Chaw Chun Jia (2509815), Ooi Jun Kang (2509855), Chen Zhi Yi (2509817)
 * Module: Module 1 (Course & Timetable), Module 3 (Leave & Quota Management),
 *         Module 4 (Academic Analytics), & Module 5 (Parent Portal & Notification Management)
 * Description: RESTful JSON API routes exposed under /api and /api/v1 with authentication and RBAC middleware.
 */
use App\Http\Controllers\Api\AlertPolicyApiController;
use App\Http\Controllers\Api\AnalyticsApiController;
use App\Http\Controllers\Api\CourseStaffController;
use App\Http\Controllers\Api\DeleteTimetableDraftController;
use App\Http\Controllers\Api\GenerateTimetableController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\ParentPortalApiController;
use App\Http\Controllers\Api\VenueController;
use App\Http\Controllers\Api\V1\AlertPolicyApiController;
use App\Http\Controllers\Api\V1\AnalyticsApiController;
use App\Http\Controllers\Api\V1\NotificationApiController;
use App\Http\Controllers\Api\V1\ParentPortalApiController;
use App\Http\Controllers\ClassReplacementApiController;
use App\Http\Controllers\CourseStaffController;
use App\Http\Controllers\DeleteTimetableDraftController;
use App\Http\Controllers\GenerateTimetableController;
use App\Http\Controllers\LeaveQuotaApiController;
use App\Http\Controllers\LeaveRequestApiController;
use App\Http\Controllers\VenueController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Module 3: Leave Application & Quota Management (Chen Zhi Yi - 2509817)
    Route::middleware(['attendchain.api:allow_internal_service', 'attendchain.role:faculty_admin,tutor,internal_service'])
        ->get('/leaves/analytics-trends', [LeaveRequestApiController::class, 'analyticsTrends']);

    Route::middleware(['attendchain.api:allow_internal_service'])
        ->get('/leaves/student/{student}', [LeaveRequestApiController::class, 'studentOverview'])
        ->whereNumber('student');

    Route::middleware(['attendchain.api'])
        ->prefix('leaves')
        ->group(function (): void {
            Route::get('/', [LeaveRequestApiController::class, 'index']);
            Route::get('/{leaveRequest}', [LeaveRequestApiController::class, 'show'])->whereNumber('leaveRequest');
        });

    Route::middleware(['attendchain.api', 'attendchain.role:student,faculty_admin'])
        ->prefix('leaves')
        ->group(function (): void {
            Route::post('/', [LeaveRequestApiController::class, 'store']);
            Route::post('/{leaveRequest}/cancel', [LeaveRequestApiController::class, 'cancel'])->whereNumber('leaveRequest');
        });

    Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin'])
        ->prefix('leaves')
        ->group(function (): void {
            Route::post('/{leaveRequest}/approve', [LeaveRequestApiController::class, 'approve'])->whereNumber('leaveRequest');
            Route::post('/{leaveRequest}/reject', [LeaveRequestApiController::class, 'reject'])->whereNumber('leaveRequest');
        });

    Route::middleware(['attendchain.api'])
        ->prefix('quotas')
        ->group(function (): void {
            Route::get('/', [LeaveQuotaApiController::class, 'index']);
            Route::get('/students/{student}', [LeaveQuotaApiController::class, 'studentQuota'])->whereNumber('student');
        });

    Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin'])
        ->put('/quotas/policies', [LeaveQuotaApiController::class, 'upsertPolicy']);

    Route::middleware(['attendchain.api'])
        ->prefix('replacements')
        ->group(function (): void {
            Route::get('/', [ClassReplacementApiController::class, 'index']);
            Route::get('/{replacementRequest}', [ClassReplacementApiController::class, 'show'])->whereNumber('replacementRequest');
        });

    Route::middleware(['attendchain.api', 'attendchain.role:tutor,faculty_admin'])
        ->prefix('replacements')
        ->group(function (): void {
            Route::post('/', [ClassReplacementApiController::class, 'store']);
            Route::post('/{replacementRequest}/cancel', [ClassReplacementApiController::class, 'cancel'])->whereNumber('replacementRequest');
        });

    Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin'])
        ->prefix('replacements')
        ->group(function (): void {
            Route::post('/{replacementRequest}/approve', [ClassReplacementApiController::class, 'approve'])->whereNumber('replacementRequest');
            Route::post('/{replacementRequest}/reject', [ClassReplacementApiController::class, 'reject'])->whereNumber('replacementRequest');
        });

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
// Module 1: Course & Timetable Management routes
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
