<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Http\Controllers\Api;

use App\Enums\AttendanceOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceIndexRequest;
use App\Http\Requests\Attendance\AttendanceReportRequest;
use App\Http\Requests\Attendance\OpenAttendanceRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Http\Resources\AttendanceWindowResource;
use App\Models\AcademicTerm;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\TeachingClass;
use App\Services\Attendance\AcademicSessionTimeResolver;
use App\Services\Attendance\AttendanceEligibilityService;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\AttendanceValidationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceSessionApiController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(AttendanceIndexRequest $request): JsonResponse
    {
        $page = $this->attendance->sessions($request->user(), $request->validated())
            ->paginate($request->integer('per_page', 20));
        $windows = AttendanceWindow::whereIn('class_session_id', $page->pluck('id'))->get()->keyBy('class_session_id');

        $termIds = $this->attendance->sessions($request->user(), [])->reorder()->select('m2_timetable.academic_term_id')
            ->distinct()->pluck('m2_timetable.academic_term_id');
        $classIds = $this->attendance->sessions($request->user(), [])->reorder()->select('m2_class.id')->distinct()->pluck('m2_class.id');
        $classes = TeachingClass::with('courseOffering.course')->whereIn('id', $classIds)->orderBy('class_code')->get()->map(fn ($class) => [
            'id' => $class->id, 'class_code' => $class->class_code, 'academic_term_id' => $class->courseOffering->academic_term_id,
            'course_id' => $class->courseOffering->course_id, 'course_offering_id' => $class->course_offering_id,
            'course_code' => $class->courseOffering->course->code, 'course_name' => $class->courseOffering->course->name,
        ]);
        $now = CarbonImmutable::now('UTC');
        $terms = AcademicTerm::whereIn('id', $termIds)->orderByDesc('start_date')->get()->map(function ($term) use ($now) {
            $day = $now->setTimezone('Asia/Kuala_Lumpur')->toDateString();

            return ['id' => $term->id, 'code' => $term->code, 'start_date' => $term->start_date->toDateString(), 'end_date' => $term->end_date->toDateString(),
                'current_week' => max(0, (int) floor($term->start_date->diffInDays(CarbonImmutable::parse(min($day, $term->end_date->toDateString())), false) / 7) + 1),
                'is_current' => $day >= $term->start_date->toDateString() && $day <= $term->end_date->toDateString()];
        });

        return response()->json([
            'classes' => $classes, 'terms' => $terms, 'server_time' => $now->toIso8601String(),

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

        if ($window === null && in_array($request->user()->getRawOriginal('role'), ['tutor', 'admin'], true)) {
            try {
                $data['eligible_students'] = app(AttendanceEligibilityService::class)->roster($session)->map(fn ($m) => [
                    'student_id' => $m->student_id, 'student_number' => $m->student->student_number, 'student_name' => $m->student->name]);
            } catch (ValidationException|HttpException) {
                $data['eligible_students'] = [];
            }
        }

        return response()->json($data)->header('Accept-CH', 'Sec-CH-UA-Mobile, Sec-CH-UA-Platform');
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
        $validated = $request->validated();
        $locationOverride = array_filter(
            array_intersect_key($validated, array_flip(['latitude', 'longitude', 'geofence_radius_meters'])),
            static fn ($v) => $v !== null,
        );

        return response()->json((new AttendanceWindowResource($this->attendance->open(
            $request->user(),
            $session,
            true,
            $locationOverride,
        )))->resolve($request), 201);
    }

    private function sessionData(Request $request, ClassSession $session, ?AttendanceWindow $window): array
    {
        $class = $session->timetableSlot->class;

        $now = CarbonImmutable::now('UTC');
        $schedule = null;
        $valid = true;
        try {
            app(AttendanceEligibilityService::class)->assertAcademicSession($session);
            $schedule = app(AcademicSessionTimeResolver::class)->resolve($session);
            $state = $this->attendance->availability($session, $window);
        } catch (ValidationException|HttpException) {
            $valid = false;
            $state = $session->status === 'cancelled' ? 'cancelled' : ($window === null ? 'not_recorded' : 'academic_unavailable');
        }
        $tutor = $request->user()->getRawOriginal('role') === 'tutor';
        $isStaff = in_array($request->user()->getRawOriginal('role'), ['tutor', 'admin'], true);
        $manage = $tutor && ($window !== null ? Gate::forUser($request->user())->allows('manage', [AttendanceWindow::class, $session, $window])
            : Gate::forUser($request->user())->allows('open', [AttendanceWindow::class, $session]));
        $counts = $window?->records()->select('outcome', 'verification_status', 'is_flagged', 'checked_in_at')->get();
        $deadline = $window?->correction_deadline_at ?? ($schedule['correction_deadline_at'] ?? null);
        $inPeriod = $deadline !== null && $now->lte($deadline);
        $ended = $schedule !== null && $now->gte($schedule['ends_at']);
        $term = $session->timetableSlot->timetable->academicTerm;

        $data = [
            'server_time' => $now->toIso8601String(), 'course_name' => $class->courseOffering->course->name,
            'course_id' => $class->courseOffering->course_id, 'course_offering_id' => $class->course_offering_id,
            'class_id' => $class->id, 'academic_term_id' => $term->id, 'academic_term_code' => $term->code,
            'academic_week' => (int) floor($term->start_date->diffInDays(CarbonImmutable::parse(substr($session->getRawOriginal('session_date'), 0, 10)), false) / 7) + 1,
            'academic_groups' => $class->academicGroups->map(fn ($g) => ['id' => $g->id, 'label' => 'Group '.$g->group_number]),
            'tutor_name' => $window?->assignedTutor?->name ?? $class->tutor?->name,
            'venue_code' => ($session->venue ?? $session->timetableSlot->venue)?->code,
            'starts_at' => isset($schedule['starts_at']) ? $schedule['starts_at']->toIso8601String() : null,
            'ends_at' => isset($schedule['ends_at']) ? $schedule['ends_at']->toIso8601String() : null,
            'earliest_open_at' => isset($schedule['earliest_open_at']) ? $schedule['earliest_open_at']->toIso8601String() : null,
            'correction_deadline_at' => $deadline?->toIso8601String(),
            'verification_status' => $counts === null ? 'not_recorded' : ($counts->every(fn ($r) => $r->verification_status->value === 'verified') ? 'verified' : 'pending'),
            'attendance_counts' => $isStaff && $counts !== null
                ? ['total' => $counts->count(), 'present' => $counts->where('outcome', AttendanceOutcome::Present)->count(),
                    'late' => $counts->where('outcome', AttendanceOutcome::Late)->count(), 'absent' => $counts->where('outcome', AttendanceOutcome::Absent)->count(),
                    'excused' => $counts->where('outcome', AttendanceOutcome::Excused)->count(),
                    'checked_in' => $counts->whereNotNull('checked_in_at')->count(),
                    'pending' => $counts->filter(fn ($r) => $r->verification_status->value === 'pending')->count(),
                    'flagged' => $counts->where('is_flagged', true)->count()] : null,
            'capabilities' => [
                'open' => $valid && $manage && $window === null && $schedule !== null && $now->gte($schedule['earliest_open_at']) && $now->lt($schedule['ends_at']),
                'manual' => $valid && $manage && $inPeriod && $schedule !== null && $now->gte($schedule['starts_at']),
                'close' => $valid && $manage && $inPeriod && $window?->first_opened_at !== null && in_array($state, ['open', 'expired'], true),
                'finalize' => $valid && $manage && $inPeriod && $ended && $window !== null && $window->first_opened_at === null && $window->finalized_at === null,
                'verify' => $valid && $manage && $window !== null && $window->suspended_at === null
                    && ($window->first_opened_at !== null || $window->finalized_at !== null)
                    && $schedule !== null && $now->gte($schedule['earliest_open_at']) && in_array($state, ['open', 'expired', 'closed'], true),
                'correct' => $valid && $manage && $inPeriod && $schedule !== null && $now->gte($schedule['starts_at']),
                'cancel' => $valid && $manage && $inPeriod && $schedule !== null && $now->gte($schedule['starts_at']),
                'credentials' => $valid && $manage && $state === 'open',
                'review' => $manage && $inPeriod && $window?->suspended_at !== null,
            ],
            'session_id' => $session->id, 'academic_status' => $session->status,
            'course_code' => $class->courseOffering->course->code, 'class_code' => $class->class_code,
            // These are explicitly labelled source clocks, not falsely serialized UTC instants.
            'academic_starts_at_raw' => $session->getRawOriginal('starts_at'),
            'academic_ends_at_raw' => $session->getRawOriginal('ends_at'),
            'replacement_for_session_id' => $session->replacement_for_session_id,
            'attendance_status' => $state,
            'timezone_configured' => in_array(config('attendance.academic_time_semantics'), ['utc_instant', 'malaysia_wall_clock'], true),
            'window' => $window ? (new AttendanceWindowResource($window))->resolve($request) : null,
        ];

        if ($isStaff) {
            $data['class_location'] = app(AttendanceValidationService::class)->resolveClassLocation($session, $window);
        }

        return $data;
    }
}
