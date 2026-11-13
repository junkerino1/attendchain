<?php

use App\Http\Controllers\CourseStaffViewController;
use App\Http\Controllers\TimetableViewController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/timetable', TimetableViewController::class)->name('timetable.index');

Route::get('/timetable/staffing', CourseStaffViewController::class)->name('timetable.staffing');
