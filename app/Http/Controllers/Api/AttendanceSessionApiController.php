<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceIndexRequest;
use App\Http\Requests\Attendance\AttendanceReportRequest;
use App\Http\Requests\Attendance\OpenAttendanceRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Http\Resources\AttendanceWindowResource;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Services\Attendance\AttendanceEligibilityService;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Attendance\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceSessionApiController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(AttendanceIndexRequest $request): JsonResponse
    {
        $page = $this->attendance->sessions($request->user(), $request->validated())
            ->paginate($request->integer('per_page', 20));
        $windows = AttendanceWindow::whereIn('class_session_id', $page->pluck('id'))->get()->keyBy('class_session_id');

        return response()->json([
            'sessions' => $page->getCollection()->map(fn ($session) => $this->sessionData($request, $session, $windows->get($session->id))),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, ClassSession $session): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewSession', [AttendanceWindow::class, $session]);
        $session->loadMissing(AttendanceEligibilityService::RELATIONS);
        $window = $this->attendance->window($session);
        $data = $this->sessionData($request, $session, $window);
        if ($request->user()->getRawOriginal('role') === 'student' && $window !== null) {
            $own = $window->records()->forStudent($request->user()->student->id)->first();
            $data['own_record'] = $own ? (new AttendanceRecordResource($own))->resolve($request) : null;
        }

        return response()->json($data);
    }

    public function roster(AttendanceReportRequest $request, ClassSession $session): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewRoster', [AttendanceWindow::class, $session]);
        $window = $this->attendance->window($session);
        abort_unless($window?->roster_frozen_at !== null, 409, 'No frozen attendance roster has been recorded.');
        $query = app(AttendanceReportingService::class)->orderedRecords($request->user(), false, $request->validated());
        $records = $query->where('attendance_window_id', $window->id)->paginate($request->integer('per_page', 20));

        return response()->json([
            'records' => AttendanceRecordResource::collection($records->getCollection())->resolve($request),
            'pagination' => ['current_page' => $records->currentPage(), 'per_page' => $records->perPage(),
                'last_page' => $records->lastPage(), 'total' => $records->total()],
        ]);
    }

    public function open(OpenAttendanceRequest $request, ClassSession $session): JsonResponse
    {
        return response()->json((new AttendanceWindowResource($this->attendance->open($request->user(), $session)))->resolve($request), 201);
    }

    private function sessionData(Request $request, ClassSession $session, ?AttendanceWindow $window): array
    {
        $class = $session->timetableSlot->class;

        return [
            'session_id' => $session->id, 'academic_status' => $session->status,
            'course_code' => $class->courseOffering->course->code, 'class_code' => $class->class_code,
            // These are explicitly labelled source clocks, not falsely serialized UTC instants.
            'academic_starts_at_raw' => $session->getRawOriginal('starts_at'),
            'academic_ends_at_raw' => $session->getRawOriginal('ends_at'),
            'replacement_for_session_id' => $session->replacement_for_session_id,
            'attendance_status' => $this->attendance->availability($session, $window),
            'timezone_configured' => in_array(config('attendance.academic_time_semantics'), ['utc_instant', 'malaysia_wall_clock'], true),
            'window' => $window ? (new AttendanceWindowResource($window))->resolve($request) : null,
        ];
    }
}
