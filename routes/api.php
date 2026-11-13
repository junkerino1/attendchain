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
use App\Http\Middleware\AuthenticateApiUser;
use App\Http\Middleware\RequireApiAdmin;
use Illuminate\Support\Facades\Route;

Route::post('/auth/google', GoogleLoginController::class)->middleware('throttle:10,1');
Route::post('/auth/dev-login', [DevLoginController::class, 'devLogin']);

Route::middleware([AuthenticateApiUser::class, 'throttle:60,1'])->group(function () {
    Route::get('/timetables', [TimetableApiController::class, 'index']);
    Route::get('/course', [CatalogController::class, 'courses']);

    Route::middleware(RequireApiAdmin::class)->group(function () {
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
