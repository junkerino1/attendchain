<?php

use App\Http\Controllers\Web\CourseStaffViewController;
use App\Http\Controllers\Web\SwaggerController;
use App\Http\Controllers\Web\TimetableViewController;
use Illuminate\Support\Facades\Route;

Route::get('/swagger', [SwaggerController::class, 'ui'])->name('swagger.ui');
Route::get('/swagger/v1/swagger.json', [SwaggerController::class, 'spec'])->name('swagger.json');
Route::redirect('/api/documentation', '/swagger')->name('swagger.docs.redirect');

Route::get('/', function () {
    return view('welcome');
});

Route::get('/timetable', TimetableViewController::class)->name('timetable.index');

Route::get('/timetable/staffing', CourseStaffViewController::class)->name('timetable.staffing');
