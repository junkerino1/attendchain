<?php

/** Author: LIM SHEREEN (2509846) | Central student check-in and complete own attendance overview. */

namespace App\Http\Controllers\Api;

use App\DTOs\Attendance\CheckInContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceReportRequest;
use App\Http\Requests\Attendance\CentralAttendanceCheckInRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Services\Attendance\AttendanceCheckInResolver;
use App\Services\Attendance\AttendanceDeviceGuard;
use App\Services\Attendance\AttendanceReportingService;
use Illuminate\Http\JsonResponse;

class AttendanceCentralApiController extends Controller
{
    public function checkIn(CentralAttendanceCheckInRequest $request, AttendanceCheckInResolver $resolver, AttendanceReportingService $reports): JsonResponse
    {
        app(AttendanceDeviceGuard::class)->assertPhone($request);
        $validated = $request->validated();
        $context = CheckInContext::fromRequest($request, $validated);
        $r = $resolver->submit($request->user(), $validated['method'], $validated['credential'], $context);
        $r->load(['window.records', 'classSession.timetableSlot.class.courseOffering.course', 'classSession.timetableSlot.timetable', 'classSession.venue', 'classSession.timetableSlot.venue']);

        return response()->json(['record' => (new AttendanceRecordResource($r))->resolve($request), 'session' => $reports->sessionDetail($r)], 201)
            ->header('Cache-Control', 'no-store, private')
            ->header('Accept-CH', 'Sec-CH-UA-Mobile, Sec-CH-UA-Platform');
    }

    public function overview(AttendanceReportRequest $request, AttendanceReportingService $reports): JsonResponse
    {
        abort_unless($request->user()?->getRawOriginal('role') === 'student', 403);
        abort_if($request->has('flagged'), 403, 'You are not permitted to filter by attendance flags.');

        return response()->json($reports->studentOverview($request->user(), $request->validated()));
    }
}
