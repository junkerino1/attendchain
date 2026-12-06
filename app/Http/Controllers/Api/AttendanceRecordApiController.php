<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceActionRequest;
use App\Http\Requests\Attendance\AttendanceReportRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Http\Resources\AttendanceWindowResource;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceReportingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceRecordApiController extends Controller
{
    public function __construct(private readonly AttendanceLifecycleService $lifecycle,
        private readonly AttendanceReportingService $reports) {}

    public function show(Request $request, AttendanceRecord $record): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $record);
        $current = $this->reports->records($request->user(), false, [])->findOrFail($record->id);

        return response()->json(array_merge((new AttendanceRecordResource($current))->resolve($request), $this->reports->sessionDetail($current)));
    }

    public function credentials(Request $request, ClassSession $session): JsonResponse
    {
        return response()->json($this->lifecycle->credentials($request->user(), $session))
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }

    public function regenerate(Request $request, ClassSession $session): JsonResponse
    {
        return response()->json($this->lifecycle->credentials($request->user(), $session, true))
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }

    public function checkIn(AttendanceActionRequest $request, ClassSession $session): JsonResponse
    {
        $data = $request->validated();

        return response()->json((new AttendanceRecordResource($this->lifecycle->checkIn(
            $request->user(), $session, $data['method'], $data['credential'])))->resolve($request), 201);
    }

    public function close(AttendanceActionRequest $request, ClassSession $session): JsonResponse
    {
        return response()->json((new AttendanceWindowResource($this->lifecycle->close(
            $request->user(), $session, $request->validated('reason'))))->resolve($request));
    }

    public function finalize(AttendanceActionRequest $request, ClassSession $session): JsonResponse
    {
        return response()->json((new AttendanceWindowResource($this->lifecycle->close(
            $request->user(), $session, $request->validated('reason'), true)))->resolve($request));
    }

    public function manual(AttendanceActionRequest $request, ClassSession $session): JsonResponse
    {
        $data = $request->validated();

        return response()->json((new AttendanceRecordResource($this->lifecycle->manual(
            $request->user(), $session, $data['student_id'], $data['outcome'], $data['reason'])))->resolve($request), 201);
    }

    public function correct(AttendanceActionRequest $request, AttendanceRecord $record): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $record);
        $data = $request->validated();

        return response()->json((new AttendanceRecordResource($this->lifecycle->correct(
            $request->user(), $record, $data['outcome'], $data['reason'], $data['version'])))->resolve($request));
    }

    public function verify(Request $request, AttendanceRecord $record): JsonResponse
    {
        Gate::forUser($request->user())->authorize('verify', $record);

        return response()->json(['records' => AttendanceRecordResource::collection(
            $this->lifecycle->verify($request->user(), $record->classSession, $record->id))->resolve($request)]);
    }

    public function verifySession(Request $request, ClassSession $session): JsonResponse
    {
        return response()->json(['records' => AttendanceRecordResource::collection(
            $this->lifecycle->verify($request->user(), $session))->resolve($request)]);
    }

    public function changes(AttendanceReportRequest $request, AttendanceRecord $record): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $record);
        $page = $record->changes()->orderByDesc('id')->paginate($request->integer('per_page', 20));

        return response()->json(['changes' => $page->getCollection()->map(fn ($event) => [
            'event_id' => $event->event_id, 'operation_id' => $event->operation_id, 'event_type' => $event->event_type,
            'actor_type' => $event->actor_type, 'actor_user_id' => $event->actor_user_id,
            'before_values' => $event->before_values, 'after_values' => $event->after_values, 'reason' => $event->reason,
            'occurred_at' => $event->occurred_at->toIso8601String(), 'audit_delivery_status' => $event->audit_delivery_status,
        ]), 'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    public function mine(AttendanceReportRequest $request): JsonResponse
    {
        abort_unless($request->user()->getRawOriginal('role') === 'student', 403);
        $filters = $request->validated();
        abort_if(isset($filters['student_id']) && (int) $filters['student_id'] !== (int) $request->user()->student?->id, 403);
        $query = $this->reports->orderedRecords($request->user(), false, $filters);
        $page = $query->paginate($request->integer('per_page', 20));

        return response()->json(['records' => $page->getCollection()->map(fn ($record) => array_merge((new AttendanceRecordResource($record))->resolve($request), $this->reports->sessionDetail($record))),
            'official_summary' => $this->reports->summary($request->user(), false, array_diff_key($filters, array_flip(['outcome', 'verification_status'])))['records'],
            'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** Scoped historical records for assigned/historical tutors, faculty admins and students. */
    public function index(AttendanceReportRequest $request): JsonResponse
    {
        $page = $this->reports->orderedRecords($request->user(), false, $request->validated())
            ->paginate($request->integer('per_page', 20));

        return response()->json(['records' => $page->getCollection()->map(fn ($record) => array_merge(
            (new AttendanceRecordResource($record))->resolve($request), $this->reports->sessionDetail($record))),
            'pagination' => ['total' => $page->total(), 'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** Includes opening/closure/review events without leaking the remainder of a student's roster. */
    public function sessionChanges(AttendanceReportRequest $request, ClassSession $session): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewRoster', [AttendanceWindow::class, $session]);
        $window = AttendanceWindow::where('class_session_id', $session->id)->firstOrFail();
        $page = $window->changes()->orderByDesc('id')->paginate($request->integer('per_page', 20));

        return response()->json(['changes' => $page->getCollection()->map(fn ($event) => [
            'event_id' => $event->event_id, 'operation_id' => $event->operation_id,
            'attendance_record_id' => $event->attendance_record_id, 'event_type' => $event->event_type,
            'actor_type' => $event->actor_type, 'actor_user_id' => $event->actor_user_id,
            'before_values' => $event->before_values, 'after_values' => $event->after_values,
            'reason' => $event->reason, 'occurred_at' => $event->occurred_at->toIso8601String(),
            'audit_delivery_status' => $event->audit_delivery_status,
        ]), 'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    public function review(AttendanceActionRequest $request, ClassSession $session): JsonResponse
    {
        return response()->json((new AttendanceWindowResource($this->lifecycle->review(
            $request->user(), $session, $request->validated('reason'))))->resolve($request));
    }
}
