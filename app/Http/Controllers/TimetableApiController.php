<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Support\AcademicCode;

use App\Enums\UserRole;
use App\Models\AcademicGroup;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\Timetable;
use App\Models\TimetableSlot;
use App\Models\Tutor;
use App\Services\ClassSessionMaterializer;
use App\Services\Timetable\TimetableCalendarView;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TimetableApiController extends Controller
{
    /** List lightweight version summaries for the admin timetable selector. */
    public function index(Request $request): JsonResponse
    {
        return $this->retrieve($request);
    }

    /** Load one admin-selected version with its complete weekly grid and filter data. */
    public function show(Request $request, Timetable $timetable): JsonResponse
    {
        return $this->retrieve($request, true, $timetable);
    }

    /** Resolve a tutor's identity from the bearer token, never from query input. */
    public function tutorTimetable(Request $request): JsonResponse
    {
        $this->validatePersonalRequest($request);

        return $this->retrieve($request, true);
    }

    /** Resolve the student's term memberships from the bearer token. */
    public function studentTimetable(Request $request): JsonResponse
    {
        $this->validatePersonalRequest($request);

        return $this->retrieve($request, true);
    }

    public function parentTimetable(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('viewChild', $student);
        $this->validatePersonalRequest($request);

        return $this->retrieve($request, true, child: $student);
    }

    /** Personal views require a term and reject attempts to select another identity. */
    private function validatePersonalRequest(Request $request): void
    {
        $request->validate([
            'term' => ['required', 'string', 'exists:academic_terms,code'],
            'week' => ['required', 'integer', 'min:1'],
            'view' => ['sometimes', 'required', 'in:calendar'],
            'tutor' => ['prohibited'], 'academic_group' => ['prohibited'],
            'student_number' => ['prohibited'], 'tutor_number' => ['prohibited'],
        ]);
    }

    /** Share filtering and serialization while loading slot relationships only for detail views. */
    private function retrieve(Request $request, bool $includeSlots = false, ?Timetable $selected = null, ?Student $child = null): JsonResponse
    {
        $input = $request->validate([
            'term' => ['required_with:tutor', 'filled', 'string', 'max:30', 'exists:academic_terms,code'],
            'academic_group' => ['sometimes', 'required', 'string', 'max:60', 'prohibits:tutor'],
            'tutor' => ['sometimes', 'required', 'string', 'max:30'],
            'state' => ['sometimes', 'in:draft,active,archived'],
            'view' => ['sometimes', 'required', 'in:weekly,calendar'],
            'week' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $admin = $user->role === UserRole::Admin;
        $view = $admin ? ($input['view'] ?? 'weekly') : 'calendar';
        $calendar = [];
        if ($includeSlots && $view === 'calendar') {
            $request->validate(['week' => ['required', 'integer', 'min:1']]);
            // Validate even when the account has no matching timetable in this term.
            $calendarTerm = $selected?->academicTerm ?? AcademicTerm::where('code', $input['term'] ?? '')->first();
            if ($calendarTerm) {
                [, , $totalWeeks] = app(TimetableCalendarView::class)->week($calendarTerm, (int) $input['week']);
                $today = CarbonImmutable::parse(CarbonImmutable::today('Asia/Kuala_Lumpur')->toDateString());
                $termStart = CarbonImmutable::parse($calendarTerm->start_date->toDateString());
                $calendar = [
                    'total_weeks' => $totalWeeks,
                    'current_week' => max(1, min($totalWeeks, 1 + intdiv((int) $termStart->diffInDays($today), 7))),
                ];
            }
        }
        abort_if($includeSlots && $view === 'weekly' && isset($input['week']), 422,
            'Use view=calendar to select a teaching week.');
        abort_unless($admin || $child !== null || in_array($user->role, [UserRole::Student, UserRole::Tutor], true), 403, 'You do not have permission to view this content.');
        abort_if(! $admin && isset($input['state']) && $input['state'] !== 'active', 403, 'You do not have permission to view this content.');
        $query = Timetable::query()->with('academicTerm');
        if ($selected !== null) {
            $query->whereKey($selected->id);
        }
        $term = $input['term'] ?? null;
        if ($term !== null) {
            $query->whereHas('academicTerm', fn ($termQuery) => $termQuery->where('code', $term));
        }
        if (! $admin || isset($input['state'])) {
            $query->where('status', $this->storedStatus($input['state'] ?? 'active'));
        }

        $tutorId = null;
        $groupIds = null;
        $groupLabel = null;
        if ($user->role === UserRole::Tutor) {
            $tutor = $user->tutor;
            abort_unless($tutor && ! isset($input['academic_group'])
                && (! isset($input['tutor']) || $input['tutor'] === $tutor->staff_number), 403, 'You do not have permission to view this content.');
            $tutorId = $tutor->id;
        } elseif (isset($input['tutor'])) {
            abort_unless($admin, 403, 'You do not have permission to view this content.');
            $tutorId = Tutor::where('staff_number', $input['tutor'])->firstOrFail()->id;
        }

        if ($child !== null || $user->role === UserRole::Student || isset($input['academic_group'])) {
            $groups = AcademicGroup::with('academicLevel.programme');
            if (! $admin) {
                $student = $child ?? $user->student;
                abort_unless($student, 403, 'Your account is not a student account.');
                $groups->whereHas('students', fn ($students) => $students->whereKey($student->id));
            }
            if ($term !== null) {
                $groups->whereHas('academicTerm', fn ($terms) => $terms->where('code', $term));
            }
            $matches = $groups->get();
            if (isset($input['academic_group'])) {
                $code = strtoupper($input['academic_group']);
                $matches = $matches->filter(function (AcademicGroup $group) use ($code): bool {
                    $level = $group->academicLevel;

                    return strtoupper(AcademicCode::groupForLevel($level, $group->group_number)) === $code;
                });
                abort_if($matches->isEmpty(), $admin ? 404 : 403, 'Academic group is unavailable to this account.');
            }
            $groupIds = $matches->modelKeys();
            $groupLabel = $matches->map(fn (AcademicGroup $group) => AcademicCode::forGroup($group))->join(', ');
        }

        // Constrain both the timetable list and its nested slots to the same scope.
        $scope = function ($slots) use ($tutorId, $groupIds): void {
            if ($tutorId !== null) {
                $slots->whereHas('class', fn ($classes) => $classes->where('tutor_id', $tutorId));
            }
            if ($groupIds !== null) {
                $slots->whereHas('class.academicGroups', fn ($groups) => $groups->whereKey($groupIds));
            }
        };
        if ($groupIds !== null || $tutorId !== null) {
            $query->whereHas('timetableSlots', $scope);
        }
        $timetables = $query->orderByDesc('academic_term_id')->orderByDesc('version')->get();
        abort_if($selected !== null && $timetables->isEmpty(), 404, 'Timetable is unavailable for these filters.');
        if (! $includeSlots) {
            return response()->json(['message' => 'Timetables retrieved successfully.',
                'timetables' => $timetables->map(fn (Timetable $timetable) => $this->summaryData($timetable))]);
        }
        // Drafts already have weekly slots before activation creates dated sessions.
        // Apply the same group/tutor scope to the nested rows to avoid exposing other classes.
        $slots = TimetableSlot::whereIn('timetable_id', $timetables->modelKeys());
        $scope($slots);
        $slots = $slots->with(['class.courseOffering.course', 'class.tutor.user:id,name',
            'class.academicGroups.academicLevel.programme.faculty', 'venue'])
            ->orderBy('day_of_week')->orderBy('start_time')->orderBy('id')->get()->groupBy('timetable_id');

        $items = $timetables->map(function (Timetable $timetable) use ($slots, $view, $input): array {
            $versionSlots = $slots->get($timetable->id, collect());
            $grid = $view === 'calendar'
                ? app(TimetableCalendarView::class)->build($timetable, $versionSlots, (int) $input['week'], fn ($slot) => $this->slotData($slot))
                : ['view' => 'weekly', 'slots' => $versionSlots->map(fn ($slot) => $this->slotData($slot))->values()];
            $rows = $grid['sessions'] ?? $grid['slots'];
            return [
                ...$this->summaryData($timetable),
                ...$grid,
                'filters' => [
                    'courses' => $rows->map(fn ($row) => ['id' => $row['course_id'], 'code' => $row['course_code'], 'name' => $row['course_name']])->unique('id')->values(),
                    'classes' => $rows->map(fn ($row) => ['id' => $row['class_id'], 'code' => $row['class_code'], 'type' => $row['class_type'], 'course_code' => $row['course_code']])->unique('id')->values(),
                    'academic_groups' => $rows->flatMap(fn ($row) => $row['academic_groups'])->unique('id')->values(),
                    'tutors' => $rows->map(fn ($row) => ['tutor_number' => $row['tutor_number'], 'name' => $row['tutor_name']])->unique('tutor_number')->values(),
                    'venues' => $rows->map(fn ($row) => ['id' => $row['venue_id'], 'code' => $row['venue_code']])->unique('id')->values(),
                ],
            ];
        });

        return response()->json(['message' => 'Timetables retrieved successfully.',
            ...($calendar !== [] ? ['calendar' => $calendar, 'academic_group' => $groupLabel] : []),
            ...($selected !== null ? ['timetable' => $items->first()] : ['timetables' => $items])]);
    }

    /** Keep version metadata identical between the list and grid responses. */
    private function summaryData(Timetable $timetable): array
    {
        return ['id' => $timetable->id, 'term' => $timetable->academicTerm->code,
            'version' => $timetable->version,
            'state' => $timetable->status === 'published' ? 'active' : $timetable->status,
            'created_at' => $timetable->created_at?->toISOString()];
    }

    /** Return only weekly grid fields, including the slot ID needed for locking drafts. */
    private function slotData(TimetableSlot $slot): array
    {
        $class = $slot->class;
        $course = $class->courseOffering->course;

        return [
            'slot_id' => $slot->id,
            'day_of_week' => $slot->day_of_week,
            'start_time' => substr($slot->start_time, 0, 5),
            'end_time' => substr($slot->end_time, 0, 5),
            'is_locked' => $slot->is_locked,
            'class_id' => $class->id,
            'class_code' => $class->class_code,
            'class_type' => $class->class_type,
            'course_code' => $course->code,
            'course_id' => $course->id,
            'offering_code' => $class->courseOffering->offering_code,
            'course_name' => $course->name,
            'tutor_name' => $class->tutor?->name,
            'tutor_number' => $class->tutor?->staff_number,
            'venue_id' => $slot->venue_id,
            'venue_code' => $slot->venue->code,
            'academic_groups' => $class->academicGroups->map(function (AcademicGroup $group): array {
                $level = $group->academicLevel;
                return ['id' => $group->id, 'code' => AcademicCode::forGroup($group),
                    'academic_level' => AcademicCode::forLevel($level),
                    'programme' => $level->programme->code, 'faculty' => $level->programme->faculty?->code];
            })->values()->all(),
        ];
    }

    /** Preserve this draft placement when generating the next version. */
    public function lock(Request $request): JsonResponse
    {
        return $this->updateSlotLock($request, true);
    }

    /** Release a draft placement so subsequent generation may move it. */
    public function unlock(Request $request): JsonResponse
    {
        return $this->updateSlotLock($request, false);
    }

    /** Serialize lock changes with generation and activation using the same term lock. */
    private function updateSlotLock(Request $request, bool $locked): JsonResponse
    {
        $input = $request->validate(['slot_id' => ['required', 'integer', 'min:1']]);
        $slot = TimetableSlot::with('timetable')->findOrFail($input['slot_id']);
        DB::transaction(function () use ($slot, $locked): void {
            AcademicTerm::whereKey($slot->timetable->academic_term_id)->lockForUpdate()->firstOrFail();
            $current = TimetableSlot::with('timetable')->lockForUpdate()->findOrFail($slot->id);
            abort_unless($current->timetable->status === 'draft', 409,
                $locked ? 'Only draft slots can be locked.' : 'Only draft slots can be unlocked.');
            $current->update(['is_locked' => $locked]);
        });

        return response()->json(['message' => $locked ? 'Timetable slot locked.' : 'Timetable slot unlocked.',
            'slot_id' => $slot->id, 'is_locked' => $locked]);
    }

    /** Activate a complete timetable and create its dated lessons atomically. */
    public function status(Request $request, ClassSessionMaterializer $materializer): JsonResponse
    {
        $input = $request->validate([
            'timetable_id' => ['required', 'integer', 'min:1'],
            'state' => ['required', 'in:draft,active,archived'],
        ]);
        $timetable = Timetable::findOrFail($input['timetable_id']);
        $sessionsCreated = DB::transaction(function () use ($timetable, $input, $materializer): int {
            $created = 0;
            // Match replacement approval's lock order before changing the active schedule.
            DB::table('session_schedule_locks')->where('id', 1)->lockForUpdate()->firstOrFail();
            AcademicTerm::whereKey($timetable->academic_term_id)->lockForUpdate()->firstOrFail();
            $current = Timetable::findOrFail($timetable->id);
            if ($input['state'] === 'active') {
                // Scoped drafts cannot become visible until every class has all its meetings.
                $required = \App\Models\TeachingClass::whereHas('courseOffering',
                    fn ($offerings) => $offerings->where('academic_term_id', $current->academic_term_id))
                    ->pluck('sessions_per_week', 'id')->sortKeys()->all();
                $scheduled = $current->timetableSlots()->pluck('class_id')->countBy()->sortKeys()->all();
                abort_if($required === [] || $required !== $scheduled, 409, 'Only a complete timetable can be activated.');
                $created = $materializer->create($current);
                Timetable::where('academic_term_id', $current->academic_term_id)->where('status', 'published')
                    ->whereKeyNot($current->id)->update(['status' => 'archived']);
            }
            $current->update(['status' => $this->storedStatus($input['state'])]);

            return $created;
        });

        return response()->json(['message' => 'Timetable state updated.', 'timetable_id' => $timetable->id, 'state' => $input['state'], 'sessions_created' => $sessionsCreated]);
    }

    private function storedStatus(string $state): string
    {
        return $state === 'active' ? 'published' : $state;
    }
}
