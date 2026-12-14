<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceReportRequest;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceLeaveService;
use App\Services\Attendance\AttendanceReportingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceIntegrationApiController extends Controller
{
    public function summary(AttendanceReportRequest $request, AttendanceReportingService $reports): JsonResponse
    {
        return response()->json($reports->summary(
            $request->user(),
            $request->attributes->get('attendchain_internal_service') === true, $request->validated()));
    }

    public function excuse(Request $request, AttendanceLeaveService $leaves): JsonResponse
    {
        abort_unless($request->attributes->get('attendchain_internal_service') === true, 403);
        $data = $request->validate(['leave_request_id' => ['required', 'integer', 'min:1']]);
        $leave = LeaveRequest::find($data['leave_request_id']);
        if ($leave === null || $leave->status !== 'approved') {
            return response()->json(['result' => 'deferred', 'synced' => false, 'changed_records' => 0,
                'message' => 'Approval is not visible as committed approved leave; the reconciliation command will recheck.'], 202);
        }

        return response()->json(['result' => 'reconciled', 'synced' => true, 'changed_records' => $leaves->reconcile($leave->id)]);
    }
}
