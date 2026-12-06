<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

use App\Http\Controllers\Api\AttendanceSessionApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['attendchain.api', 'attendchain.role:student,tutor,faculty_admin', 'throttle:60,1'])
    ->prefix('attendance')->name('attendance.')->group(function (): void {
        Route::get('/sessions', [AttendanceSessionApiController::class, 'index'])->name('sessions.index');
        Route::get('/sessions/{session}', [AttendanceSessionApiController::class, 'show'])->whereNumber('session')->name('sessions.show');
        Route::get('/sessions/{session}/roster', [AttendanceSessionApiController::class, 'roster'])->whereNumber('session')->name('sessions.roster');
        Route::post('/sessions/{session}/open', [AttendanceSessionApiController::class, 'open'])
            ->whereNumber('session')->middleware(['attendchain.role:tutor', 'throttle:6,1'])->name('sessions.open');
    });
