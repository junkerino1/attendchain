<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */
use App\Http\Controllers\Api\AttendanceCentralApiController;
use App\Http\Controllers\Api\AttendanceIntegrationApiController;
use App\Http\Controllers\Api\AttendanceRecordApiController;
use App\Http\Controllers\Api\AttendanceSessionApiController;
use App\Http\Controllers\Api\AttendanceBrowseApiController;
use Illuminate\Support\Facades\Route;

// Record reads are child-scoped for parents; full rosters and tutor mutations stay separate.
Route::middleware(['attendchain.api', 'attendchain.role:student,tutor,faculty_admin,parent', 'throttle:60,1'])
    ->prefix('attendance')->name('attendance.')->group(function (): void {
        Route::get('/records/{record}', [AttendanceRecordApiController::class, 'show'])->whereNumber('record')->name('records.show');
        Route::get('/records', [AttendanceRecordApiController::class, 'index'])->name('records.index');
        Route::get('/records/{record}/changes', [AttendanceRecordApiController::class, 'changes'])->whereNumber('record')->name('records.changes');
    });

Route::middleware(['attendchain.api', 'attendchain.role:student,tutor,faculty_admin', 'throttle:60,1'])
    ->prefix('attendance')->name('attendance.')->group(function (): void {
        Route::post('/check-ins', [AttendanceCentralApiController::class, 'checkIn'])->middleware('attendchain.role:student')->name('check-ins');
        Route::get('/my-overview', [AttendanceCentralApiController::class, 'overview'])->middleware('attendchain.role:student')->name('my-overview');
        Route::get('/browse', AttendanceBrowseApiController::class)->middleware('attendchain.role:faculty_admin')->name('browse');
        Route::get('/sessions', [AttendanceSessionApiController::class, 'index'])->name('sessions.index');
        Route::get('/sessions/{session}', [AttendanceSessionApiController::class, 'show'])->whereNumber('session')->name('sessions.show');
        Route::get('/sessions/{session}/roster', [AttendanceSessionApiController::class, 'roster'])->whereNumber('session')->name('sessions.roster');
        Route::post('/sessions/{session}/open', [AttendanceSessionApiController::class, 'open'])
            ->whereNumber('session')->middleware(['attendchain.role:tutor', 'throttle:6,1'])->name('sessions.open');
        Route::get('/sessions/{session}/changes', [AttendanceRecordApiController::class, 'sessionChanges'])->whereNumber('session')->name('sessions.changes');
        Route::get('/my-records', [AttendanceRecordApiController::class, 'mine'])->name('my-records');
        Route::post('/sessions/{session}/check-ins', [AttendanceRecordApiController::class, 'checkIn'])
            ->whereNumber('session')->middleware('attendchain.role:student')->name('sessions.check-ins');
        Route::middleware('attendchain.role:tutor')->group(function (): void {
            Route::post('/sessions/{session}/review', [AttendanceRecordApiController::class, 'review'])->whereNumber('session')->name('sessions.review');
            Route::post('/sessions/{session}/close', [AttendanceRecordApiController::class, 'close'])->whereNumber('session')->name('sessions.close');
            Route::post('/sessions/{session}/finalize', [AttendanceRecordApiController::class, 'finalize'])->whereNumber('session')->name('sessions.finalize');
            Route::get('/sessions/{session}/credentials', [AttendanceRecordApiController::class, 'credentials'])->whereNumber('session')->name('sessions.credentials');
            Route::post('/sessions/{session}/pin/regenerate', [AttendanceRecordApiController::class, 'regenerate'])
                ->whereNumber('session')->middleware('throttle:6,1')->name('sessions.pin.regenerate');
            Route::post('/sessions/{session}/manual-records', [AttendanceRecordApiController::class, 'manual'])->whereNumber('session')->name('sessions.manual-records');
            Route::post('/sessions/{session}/verify', [AttendanceRecordApiController::class, 'verifySession'])->whereNumber('session')->name('sessions.verify');
            Route::post('/records/{record}/verify', [AttendanceRecordApiController::class, 'verify'])->whereNumber('record')->name('records.verify');
            Route::post('/records/{record}/cancel', [AttendanceRecordApiController::class, 'cancel'])->whereNumber('record')->name('records.cancel');
            Route::patch('/records/{record}', [AttendanceRecordApiController::class, 'correct'])->whereNumber('record')->name('records.update');
        });
    });


Route::middleware(['attendchain.api:allow_internal_service', 'throttle:60,1'])->prefix('attendance')->name('attendance.')->group(function (): void {
    Route::get('/analytics-summary', [AttendanceIntegrationApiController::class, 'summary'])
        ->middleware('attendchain.role:student,tutor,faculty_admin,parent,internal_service')->name('analytics-summary');
    Route::post('/excuse-from-leave', [AttendanceIntegrationApiController::class, 'excuse'])
        ->middleware('attendchain.role:internal_service')->name('excuse-from-leave');
});
