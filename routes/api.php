<?php

use App\Http\Controllers\CourseStaffController;
use App\Http\Controllers\GoogleLoginController;
use App\Http\Controllers\DevLoginController;
use App\Http\Controllers\CourseStaffViewController;
use App\Http\Controllers\DeleteTimetableDraftController;
use App\Http\Controllers\GenerateTimetableController;
use App\Http\Controllers\VenueController;
use App\Http\Controllers\TimetableApiController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\StudentGroupController;
use App\Http\Controllers\ClassReplacementController;
use App\Http\Middleware\RequireApiTeachingStaff;
use App\Http\Middleware\AuthenticateApiUser;
use App\Http\Middleware\RequireApiAdmin;
use Illuminate\Support\Facades\Route;

Route::post('/auth/google', GoogleLoginController::class)->middleware('throttle:10,1');
Route::post('/auth/dev-login', [DevLoginController::class, 'devLogin']);

Route::middleware([AuthenticateApiUser::class, 'throttle:60,1'])->group(function () {
    Route::get('/timetables', [TimetableApiController::class, 'index']);
    Route::post('/student/academic-group', StudentGroupController::class);
    Route::get('/course', [CatalogController::class, 'courses']);

    Route::middleware(RequireApiTeachingStaff::class)->group(function () {
        Route::get('/class/replacement', [ClassReplacementController::class, 'needed']);
        Route::get('/class/replacement/{session}/candidates', [ClassReplacementController::class, 'candidates'])->whereNumber('session');
        Route::get('/class/replacement/request', [ClassReplacementController::class, 'requests']);
        Route::post('/class/replacement/request', [ClassReplacementController::class, 'replacement']);
        Route::post('/class/cancellation', [ClassReplacementController::class, 'cancellation']);
    });

    Route::middleware(RequireApiAdmin::class)->group(function () {
        Route::post('/holidays', [ClassReplacementController::class, 'holidays']);
        Route::post('/class/replacement/decision', [ClassReplacementController::class, 'decision']);
        Route::post('/tutor', [CatalogController::class, 'storeTutor']);
        Route::post('/course', [CatalogController::class, 'storeCourse']);
        Route::post('/timetable-slots/lock', [TimetableApiController::class, 'lock']);
        Route::post('/timetables/status', [TimetableApiController::class, 'status']);
        Route::get('/timetables/staffing', [CourseStaffViewController::class, 'view']);
        Route::post('/timetables/generate', [GenerateTimetableController::class, 'generate'])
            ->middleware('throttle:6,1');

        Route::delete('/timetables/drafts/{draft}', [DeleteTimetableDraftController::class, 'delete']);
        
        Route::middleware('throttle:30,1')->group(function () {
            Route::get('/tutor/eligibility', [CourseStaffController::class, 'listEligibility']);
            Route::post('/tutor/eligibility', [CourseStaffController::class, 'storeEligibility']);
            Route::post('/course/assign', [CourseStaffController::class, 'assignByOfferingCode']);
            Route::post('/class/assign', [CourseStaffController::class, 'assignClass']);
        });

        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/venue', [VenueController::class, 'store']);
            Route::put('/venue', [VenueController::class, 'update']);
            Route::post('/venue/unavailabilities', [VenueController::class, 'storeUnavailability']);
        });
    });
    Route::get('/tutor/{faculty_code?}', [CatalogController::class, 'tutors']);
});
