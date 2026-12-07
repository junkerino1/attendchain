<?php

/** Author: LIM SHEREEN (2509846) | Central student check-in and complete own attendance overview. */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceReportRequest;
use App\Http\Requests\Attendance\CentralAttendanceCheckInRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Services\Attendance\AttendanceCheckInResolver;
use App\Services\Attendance\AttendanceReportingService;
use Illuminate\Http\JsonResponse;

class AttendanceCentralApiController extends Controller
{
    public function checkIn(CentralAttendanceCheckInRequest $request, AttendanceCheckInResolver $resolver, AttendanceReportingService $reports): JsonResponse
    {
        $r = $resolver->submit($request->user(), $request->validated('method'), $request->validated('credential'));
        $r->load(['window.records', 'classSession.timetableSlot.class.courseOffering.course', 'classSession.timetableSlot.timetable', 'classSession.venue', 'classSession.timetableSlot.venue']);

        return response()->json(['record' => (new AttendanceRecordResource($r))->resolve($request), 'session' => $reports->sessionDetail($r)], 201)->header('Cache-Control', 'no-store, private');
    }

    public function overview(AttendanceReportRequest $request, AttendanceReportingService $reports): JsonResponse
    {
        abort_unless($request->user()?->getRawOriginal('role') === 'student', 403);

        return response()->json($reports->studentOverview($request->user(), $request->validated()));
    }
}
