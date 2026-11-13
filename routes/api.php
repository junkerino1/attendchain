<?php

use App\Http\Controllers\CourseStaffController;
use App\Http\Controllers\DeleteTimetableDraftController;
use App\Http\Controllers\GenerateTimetableController;
use App\Http\Controllers\VenueController;
use Illuminate\Support\Facades\Route;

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
