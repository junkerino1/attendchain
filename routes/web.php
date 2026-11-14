<?php

use App\Http\Controllers\Web\CourseStaffViewController;
use App\Http\Controllers\Web\SwaggerController;
use App\Http\Controllers\Web\TimetableViewController;
use Illuminate\Support\Facades\Route;

Route::get('/swagger', [SwaggerController::class, 'ui'])->name('swagger.ui');
Route::get('/swagger/swagger.json', [SwaggerController::class, 'spec'])->name('swagger.json');
Route::redirect('/api/documentation', '/swagger')->name('swagger.docs.redirect');

Route::get('/', function () {
    return response()->json(['message' => 'AttendChain API is running.']);
});

Route::get('/up', fn () => response()->json(['message' => 'Application is healthy.']));
