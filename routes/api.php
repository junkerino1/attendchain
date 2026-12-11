<?php

// Author: LIM SHEREEN (2509846) | Additive M2 API registration.
require __DIR__.'/attendance.php';

/**
 * Author: Chaw Chun Jia (2509815), Ooi Jun Kang (2509855), Chen Zhi Yi (2509817), Leong Kai Sheng
 * Module: Module 1 (Course & Timetable), Module 3 (Leave & Quota Management),
 *         Module 4 (Academic Analytics), Module 5 (Parent Portal & Notification Management),
 *         Module 6 (Blockchain Audit, Logging & AI Management), & Module 7 (User Module)
 * Description: RESTful JSON API routes exposed under /api with authentication and RBAC middleware.
 */
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AlertPolicyApiController;
use App\Http\Controllers\Api\AnalyticsApiController;
use App\Http\Controllers\Api\AuditLogApiController;
use App\Http\Controllers\Api\MediaStorageApiController;
use App\Http\Controllers\Api\ParentLinkApiController;
use App\Http\Controllers\Api\UserManagementApiController;
use App\Http\Controllers\CourseStaffController;
use App\Http\Controllers\DeleteTimetableDraftController;
use App\Http\Controllers\GenerateTimetableController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\ParentPortalApiController;
use App\Http\Controllers\Api\TutorContactApiController;
use App\Http\Controllers\VenueController;
use App\Http\Controllers\ClassReplacementApiController;
use App\Http\Controllers\LeaveQuotaApiController;
use App\Http\Controllers\LeaveRequestApiController;
use App\Http\Controllers\GoogleLoginController;
use App\Http\Controllers\DevLoginController;
use App\Http\Controllers\CourseStaffViewController;
use App\Http\Controllers\TimetableApiController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\AcademicSetupController;
use App\Http\Controllers\StudentGroupController;
use App\Http\Controllers\ClassReplacementController;
use App\Http\Middleware\ApiEnvelope;
use App\Http\Middleware\RequireApiTeachingStaff;
use App\Http\Middleware\AuthenticateApiUser;
use App\Http\Middleware\RequireApiAdmin;

// Additive M3 approved-leave retrieval for M2; existing M3 routes remain unchanged.
Route::middleware(['attendchain.api:allow_internal_service', 'throttle:60,1'])
    ->get('/leaves/student/{student}/approved', [\App\Http\Controllers\ApprovedStudentLeaveController::class, 'index'])
    ->whereNumber('student');

// Module 3: Leave Application & Quota Management (Chen Zhi Yi - 2509817)
Route::middleware(['attendchain.api:allow_internal_service', 'attendchain.role:faculty_admin,internal_service'])
    ->get('/leaves/analytics-trends', [LeaveRequestApiController::class, 'analyticsTrends']);

Route::middleware(['attendchain.api:allow_internal_service'])
    ->get('/leaves/student/{student}', [LeaveRequestApiController::class, 'studentOverview'])
    ->whereNumber('student');

Route::middleware(['attendchain.api'])
    ->prefix('leaves')
    ->group(function (): void {
        Route::get('/', [LeaveRequestApiController::class, 'index']);
        Route::get('/options', [LeaveRequestApiController::class, 'options']);
        Route::get('/{leaveRequest}', [LeaveRequestApiController::class, 'show'])->whereNumber('leaveRequest');
        Route::get('/{leaveRequest}/attachment', [LeaveRequestApiController::class, 'downloadAttachment'])->whereNumber('leaveRequest');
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
        Route::get('/options', [ClassReplacementApiController::class, 'options']);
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
Route::middleware(['attendchain.api:allow_internal_service', 'attendchain.role:faculty_admin,tutor,student,parent,internal_service', 'throttle:module4-analytics-read'])
    ->get('/analytics/policies/effective', [AlertPolicyApiController::class, 'effective']);

Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin,tutor', 'throttle:module4-analytics-read'])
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

Route::prefix('analytics')
    ->group(function (): void {
        Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin', 'throttle:module4-analytics-write', 'audit.auto:analytics,alert_policy_updated'])
            ->put('/policies', [AlertPolicyApiController::class, 'upsert']);
        Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin', 'throttle:module4-analytics-write', 'audit.auto:analytics,low_attendance_alerts_triggered'])
            ->post('/low-attendance/notify', [AnalyticsApiController::class, 'notifyLowAttendance']);
    });

// Module 5: Parent Portal (Strictly Linked Parents only)
Route::middleware(['attendchain.api', 'attendchain.role:parent', 'throttle:module5-portal-read'])
    ->prefix('parent')
    ->group(function (): void {
        Route::get('/students', [ParentPortalApiController::class, 'students']);
        Route::get('/students/{student}/overview', [ParentPortalApiController::class, 'studentOverview']);
        Route::get('/students/{student}/timetable', [TimetableApiController::class, 'parentTimetable'])->whereNumber('student');
    });

// Student conversations with their assigned tutors
Route::middleware(['attendchain.api', 'attendchain.role:student,tutor'])->prefix('tutor-contact')->group(function (): void {
    Route::middleware('throttle:module5-portal-read')->group(function (): void {
        Route::get('/options', [TutorContactApiController::class, 'options'])->middleware('attendchain.role:student');
        Route::get('/conversations', [TutorContactApiController::class, 'index']);
        Route::get('/conversations/{conversation}/messages', [TutorContactApiController::class, 'show'])->whereNumber('conversation');
    });
    Route::middleware('throttle:module5-notification-write')->group(function (): void {
        Route::post('/conversations', [TutorContactApiController::class, 'store'])->middleware('attendchain.role:student');
        Route::post('/conversations/{conversation}/messages', [TutorContactApiController::class, 'reply'])->whereNumber('conversation');
    });
});

// Module 5: Notifications (User inbox + Admin/Service dispatch & retry)
Route::prefix('notifications')
    ->group(function (): void {
        Route::middleware(['attendchain.api', 'throttle:module5-portal-read'])
            ->get('/', [NotificationApiController::class, 'index']);
        Route::middleware(['attendchain.api', 'throttle:module5-notification-write'])
            ->post('/read-all', [NotificationApiController::class, 'markAllRead']);
        Route::middleware(['attendchain.api', 'throttle:module5-notification-write'])
            ->patch('/{notification}/read', [NotificationApiController::class, 'markRead']);
    });

Route::middleware(['attendchain.api:allow_internal_service', 'attendchain.role:faculty_admin,internal_service', 'throttle:module5-notification-write', 'audit.auto:notifications,notification_dispatched'])
    ->post('/notifications/dispatch', [NotificationApiController::class, 'dispatch']);

Route::middleware(['attendchain.api', 'attendchain.role:faculty_admin', 'throttle:module5-notification-write', 'audit.auto:notifications,notification_retried'])
    ->post('/notifications/{notification}/retry', [NotificationApiController::class, 'retry']);

// Shared S3 Media Storage (Images & PDFs, max 10MB)
Route::prefix('media')
    ->group(function (): void {
        Route::middleware(['attendchain.api', 'throttle:module5-notification-write', 'audit.auto:media,media_uploaded'])
            ->post('/upload', [MediaStorageApiController::class, 'upload']);
        Route::middleware(['attendchain.api', 'throttle:module5-portal-read'])
            ->get('/file', [MediaStorageApiController::class, 'show']);
    });

// Module 6: Blockchain Audit, Logging & AI Management (Leong Kai Sheng)
Route::withoutMiddleware([ApiEnvelope::class])
    ->prefix('audit-logs')
    ->group(function (): void {
        Route::middleware(['standard.api', 'throttle:module6-audit-write', 'attendchain.api:allow_internal_service'])
            ->post('/', [AuditLogApiController::class, 'store']);

        Route::middleware(['standard.api', 'throttle:module6-audit-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/', [AuditLogApiController::class, 'index']);

        Route::middleware(['standard.api', 'throttle:module6-audit-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/stats', [AuditLogApiController::class, 'stats']);

        Route::middleware(['standard.api', 'throttle:module6-audit-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/export', [AuditLogApiController::class, 'export']);

        Route::middleware(['standard.api', 'throttle:module6-audit-verify', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/verify-chain', [AuditLogApiController::class, 'verifyChain']);

        Route::middleware(['standard.api', 'throttle:module6-audit-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/chain-health', [AuditLogApiController::class, 'chainHealth']);

        Route::middleware(['standard.api', 'throttle:module6-audit-verify', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/ai/digest', [AuditLogApiController::class, 'aiDigest']);

        Route::middleware(['standard.api', 'throttle:module6-audit-verify', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/ai/investigate', [AuditLogApiController::class, 'aiInvestigate']);

        Route::middleware(['standard.api', 'throttle:module6-audit-verify', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/ai/ask', [AuditLogApiController::class, 'aiAsk']);

        Route::middleware(['standard.api', 'throttle:module6-audit-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/{log}', [AuditLogApiController::class, 'show'])
            ->whereNumber('log');

        Route::middleware(['standard.api', 'throttle:module6-audit-verify', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/{log}/verify', [AuditLogApiController::class, 'verify'])
            ->whereNumber('log');

        Route::middleware(['standard.api', 'throttle:module6-audit-write', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/{log}/anchor', [AuditLogApiController::class, 'anchor'])
            ->whereNumber('log');

        Route::middleware(['standard.api', 'throttle:module6-audit-write', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/{log}/summarize', [AuditLogApiController::class, 'summarize'])
            ->whereNumber('log');
    });

// Module 7: User Module & Parent-Student Linking (Leong Kai Sheng)
Route::withoutMiddleware([ApiEnvelope::class])
    ->prefix('users')
    ->group(function (): void {
        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api'])
            ->get('/me', [UserManagementApiController::class, 'me']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api'])
            ->post('/me/token', [UserManagementApiController::class, 'rotateToken']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api'])
            ->delete('/me/token', [UserManagementApiController::class, 'revokeToken']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api:allow_internal_service'])
            ->get('/role', [UserManagementApiController::class, 'resolveRole']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api'])
            ->post('/login-audit', [UserManagementApiController::class, 'recordLogin']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api:allow_internal_service'])
            ->get('/parent-links', [ParentLinkApiController::class, 'index']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/parent-links', [ParentLinkApiController::class, 'storeDirectLink']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api:allow_internal_service'])
            ->get('/parent-links/verify', [ParentLinkApiController::class, 'verify']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api', 'attendchain.role:student,parent,faculty_admin'])
            ->get('/parent-links/invitations', [ParentLinkApiController::class, 'listInvitations']);

        Route::middleware(['standard.api', 'throttle:module7-parent-invite', 'attendchain.api', 'attendchain.role:student,faculty_admin'])
            ->post('/parent-links/invitations', [ParentLinkApiController::class, 'createInvitation']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api', 'attendchain.role:student,faculty_admin'])
            ->delete('/parent-links/invitations/{invitation}', [ParentLinkApiController::class, 'revokeInvitation'])
            ->whereNumber('invitation');

        Route::middleware(['standard.api', 'throttle:module7-parent-invite', 'attendchain.api', 'attendchain.role:parent'])
            ->post('/parent-links/accept', [ParentLinkApiController::class, 'acceptInvitation']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api', 'attendchain.role:student,parent,faculty_admin'])
            ->delete('/parent-links/{student}', [ParentLinkApiController::class, 'revoke'])
            ->whereNumber('student');

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/stats', [UserManagementApiController::class, 'stats']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/options', [UserManagementApiController::class, 'options']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/export', [UserManagementApiController::class, 'export']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->patch('/bulk-status', [UserManagementApiController::class, 'bulkUpdateStatus']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->get('/', [UserManagementApiController::class, 'index']);

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->post('/', [UserManagementApiController::class, 'store']);

        Route::middleware(['standard.api', 'throttle:module7-user-read', 'attendchain.api'])
            ->get('/{user}', [UserManagementApiController::class, 'show'])
            ->whereNumber('user');

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api'])
            ->patch('/{user}', [UserManagementApiController::class, 'update'])
            ->whereNumber('user');

        Route::middleware(['standard.api', 'throttle:module7-user-write', 'attendchain.api', 'attendchain.role:faculty_admin'])
            ->patch('/{user}/status', [UserManagementApiController::class, 'updateStatus'])
            ->whereNumber('user');
    });

/*

Author: Ooi Jun Kang (2509855)
DOWN HERE IS ALL JK'S ENDPOINT DONT TOUCH

*/

Route::post('/auth/google', GoogleLoginController::class)->middleware('throttle:10,1');
Route::post('/auth/dev-login', [DevLoginController::class, 'devLogin']);

// Separate buckets prevent ordinary setup requests consuming the expensive generation allowance.
\Illuminate\Support\Facades\RateLimiter::for('jk-generation', fn (\Illuminate\Http\Request $request) =>
    \Illuminate\Cache\RateLimiting\Limit::perMinute(6)->by('jk-generation:'.($request->user()?->id ?? $request->ip())));
\Illuminate\Support\Facades\RateLimiter::for('jk-write', fn (\Illuminate\Http\Request $request) =>
    \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('jk-write:'.($request->user()?->id ?? $request->ip())));

Route::middleware([AuthenticateApiUser::class, 'throttle:60,1'])->group(function () {
    Route::middleware(\App\Http\Middleware\RequireApiRole::class.':tutor')->group(function () {
        Route::get('/tutor/availability', [\App\Http\Controllers\TutorAvailabilityController::class, 'index']);
        Route::put('/tutor/availability', [\App\Http\Controllers\TutorAvailabilityController::class, 'update'])
            ->middleware('throttle:jk-write');
    });
    Route::get('/tutor/timetable', [TimetableApiController::class, 'tutorTimetable'])
        ->middleware(\App\Http\Middleware\RequireApiRole::class.':tutor');
    Route::get('/student/timetable', [TimetableApiController::class, 'studentTimetable'])
        ->middleware(\App\Http\Middleware\RequireApiRole::class.':student');
    Route::post('/student/academic-group', StudentGroupController::class);
    Route::get('/course', [CatalogController::class, 'courses']);
    Route::get('/faculty', [CatalogController::class, 'faculties']);
    Route::get('/term-code', [CatalogController::class, 'getTermCode']);
    Route::get('/academic-level', [CatalogController::class, 'getAcademicLevel']);
    Route::get('/programme', [AcademicSetupController::class, 'index']);
    Route::get('/programme/{programme_code}', [AcademicSetupController::class, 'show']);

    Route::middleware(RequireApiTeachingStaff::class)->group(function () {
        Route::get('/venues/available', \App\Http\Controllers\ReplacementAvailabilityController::class);
        Route::get('/class/replacement', [ClassReplacementController::class, 'needed']);
        Route::get('/class/replacement/{session}/candidates', [ClassReplacementController::class, 'candidates'])->whereNumber('session');
        Route::get('/class/replacement/request', [ClassReplacementController::class, 'requests']);
        Route::post('/class/replacement/request', [ClassReplacementController::class, 'replacement']);
        Route::post('/class/cancellation', [ClassReplacementController::class, 'cancellation']);
    });

    Route::middleware(RequireApiAdmin::class)->group(function () {
        Route::get('/timetables', [TimetableApiController::class, 'index']);
        Route::get('/timetables/{timetable}', [TimetableApiController::class, 'show'])->whereNumber('timetable');
        Route::get('/academic-groups', [CatalogController::class, 'academicGroups']);
        Route::get('/academic-groups/{group}/students', \App\Http\Controllers\AcademicGroupStudentsController::class)->whereNumber('group');
        Route::get('/venue', [VenueController::class, 'index']);
        Route::get('/venue/{venue}', [VenueController::class, 'show'])->whereNumber('venue');
        Route::post('/holidays', [ClassReplacementController::class, 'holidays']);
        Route::post('/class/replacement/decision', [ClassReplacementController::class, 'decision']);
        Route::post('/tutor', [CatalogController::class, 'storeTutor']);
        Route::post('/course', [\App\Http\Controllers\AcademicCatalogueController::class, 'course']);
        Route::put('/course/{code}', [\App\Http\Controllers\AcademicCatalogueController::class, 'updateCourse']);
        Route::post('/programme', [\App\Http\Controllers\AcademicCatalogueController::class, 'programme']);
        Route::get('/academic-level/{level}/courses', [\App\Http\Controllers\AcademicCatalogueController::class, 'curriculum']);
        Route::put('/academic-level/{level}/courses', [\App\Http\Controllers\AcademicCatalogueController::class, 'updateCurriculum']);
        Route::get('/term-setup/current', [\App\Http\Controllers\TermSetupController::class, 'current']);
        Route::get('/term-setup', [\App\Http\Controllers\TermSetupController::class, 'index']);
        Route::post('/term-setup/groups', [\App\Http\Controllers\TermSetupController::class, 'groups']);
        Route::post('/academic-groups/students', [AcademicSetupController::class, 'students']);
        Route::post('/academic-groups/distribute', \App\Http\Controllers\StudentDistributionController::class)->middleware('throttle:jk-write');
        Route::post('/course/eligibility', [\App\Http\Controllers\CourseEligibilityController::class, 'append']);
        Route::put('/course/{code}/eligibility', [\App\Http\Controllers\CourseEligibilityController::class, 'replace']);
        Route::put('/tutor/eligibility', [\App\Http\Controllers\CourseEligibilityController::class, 'tutor']);
        Route::post('/offerings', [\App\Http\Controllers\TermSetupController::class, 'offering']);
        Route::post('/timetable-slots/lock', [TimetableApiController::class, 'lock']);
        Route::post('/timetable-slots/unlock', [TimetableApiController::class, 'unlock']);
        Route::post('/timetables/status', [TimetableApiController::class, 'status']);
        Route::get('/timetables/staffing', [CourseStaffViewController::class, 'view']);
        Route::post('/timetables/generate', [GenerateTimetableController::class, 'generate'])
            ->middleware('throttle:jk-generation');

        Route::delete('/timetables/drafts/{draft}', [DeleteTimetableDraftController::class, 'delete']);
        
        Route::middleware('throttle:jk-write')->group(function () {
            Route::get('/teacher/eligibility', [CourseStaffController::class, 'listEligibility']);
            Route::post('/teacher/eligibility', [CourseStaffController::class, 'storeEligibility']);
            Route::get('/tutor/eligibility', [CourseStaffController::class, 'listEligibility']);
            Route::get('/course/eligibility', [CourseStaffController::class, 'listCourseEligibility']);
            Route::get('/course/tutor', [CourseStaffController::class, 'courseTutors']);
            Route::post('/tutor/eligibility', [CourseStaffController::class, 'storeEligibility']);
            Route::post('/course/assign', [CourseStaffController::class, 'assignByOfferingCode']);
            Route::post('/class/assign', [CourseStaffController::class, 'assignClass']);
        });

        Route::middleware('throttle:jk-write')->group(function () {
            Route::post('/venue', [VenueController::class, 'store']);
            Route::put('/venue', [VenueController::class, 'update']);
            Route::post('/venue/unavailabilities', [VenueController::class, 'storeUnavailability']);
        });
    });
    Route::get('/tutor/{faculty_code?}', [CatalogController::class, 'tutors']);
});
