<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Support\AcademicCode;

use App\Enums\UserRole;
use App\Models\AcademicGroup;
use App\Models\AcademicTerm;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use App\Models\Timetable;
use App\Models\TimetableSlot;
use App\Models\Tutor;
use App\Services\ClassSessionMaterializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TimetableApiController extends Controller
{
    /** Filter versions and slots using the authenticated account's own profile. */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'term' => ['required_with:tutor,week', 'filled', 'string', 'max:30', 'exists:academic_terms,code'],
            'academic_group' => ['sometimes', 'required', 'string', 'max:60', 'prohibits:tutor'],
            'tutor' => ['sometimes', 'required', 'string', 'max:30'],
            'state' => ['sometimes', 'in:draft,active,archived'],
            'week' => ['sometimes', 'required', 'integer', 'between:1,14'],
        ]);
        $user = $request->user();
        $admin = $user->role === UserRole::Admin;
        abort_unless($admin || in_array($user->role, [UserRole::Student, UserRole::Tutor], true), 403, 'You do not have permission to view this content.');
        abort_if(! $admin && isset($input['state']) && $input['state'] !== 'active', 403, 'You do not have permission to view this content.');
        $query = Timetable::query()->with('academicTerm');
        $term = $input['term'] ?? null;
        if ($term !== null) {
            $query->whereHas('academicTerm', fn ($termQuery) => $termQuery->where('code', $term));
        }
        if (! $admin || isset($input['state'])) {
            $query->where('status', $this->storedStatus($input['state'] ?? 'active'));
        }

        $tutorId = null;
        $groupIds = null;
        if ($user->role === UserRole::Tutor) {
            $tutor = $user->tutor;
            abort_unless($tutor && ! isset($input['academic_group'])
                && (! isset($input['tutor']) || $input['tutor'] === $tutor->staff_number), 403, 'You do not have permission to view this content.');
            $tutorId = $tutor->id;
        } elseif (isset($input['tutor'])) {
            abort_unless($admin, 403, 'You do not have permission to view this content.');
            $tutorId = Tutor::where('staff_number', $input['tutor'])->firstOrFail()->id;
        }

        if ($user->role === UserRole::Student || isset($input['academic_group'])) {
            $groups = AcademicGroup::with('academicLevel.programme');
            if (! $admin) {
                $student = $user->student;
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
        // Query actual lessons. Weekly slots supply their class and room metadata.
        $sessions = ClassSession::whereHas('timetableSlot', function ($slots) use ($scope, $timetables): void {
            $slots->whereIn('timetable_id', $timetables->modelKeys());
            $scope($slots);
        })->with(['timetableSlot.class.courseOffering.course', 'timetableSlot.class.tutor.user:id,name', 'timetableSlot.venue', 'venue'])
            ->orderBy('starts_at')->orderBy('id')->get()
            ->groupBy(fn (ClassSession $session) => $session->timetableSlot->timetable_id);

        $items = $timetables->map(function (Timetable $timetable) use ($sessions, $input, $admin): array {
            $termStart = CarbonImmutable::parse($timetable->academicTerm->start_date->toDateString())->startOfDay();
            $termEnd = CarbonImmutable::parse($timetable->academicTerm->end_date->toDateString())->endOfDay();
            $from = isset($input['week']) ? $termStart->addWeeks((int) $input['week'] - 1) : $termStart;
            $until = isset($input['week']) ? $from->addWeek() : $termEnd->addSecond();
            abort_if(isset($input['week']) && $from->gt($termEnd), 422, 'The requested week is outside this academic term.');

            $lessons = $sessions->get($timetable->id, collect())->filter(fn (ClassSession $session) =>
                $session->starts_at->gte($from) && $session->starts_at->lt($until) && $session->starts_at->lte($termEnd));

            return [
                ...($admin ? ['id' => $timetable->id] : []),
                'term' => $timetable->academicTerm->code,
                'version' => $timetable->version,
                'state' => $timetable->status === 'published' ? 'active' : $timetable->status,
                'sessions' => $lessons->map(fn (ClassSession $session) => $this->sessionData($session, $termStart))->values(),
            ];
        });

        return response()->json(['message' => 'Timetables retrieved successfully.', 'timetables' => $items]);
    }

    /** Use actual lesson dates and times so rescheduled sessions appear in their new week. */
    private function sessionData(ClassSession $session, CarbonImmutable $termStart): array
    {
        $slot = $session->timetableSlot;
        $class = $slot->class;
        $course = $class->courseOffering->course;

        return [
            'session_id' => $session->id,
            'date' => $session->starts_at->toDateString(),
            'week' => intdiv((int) $termStart->diffInDays($session->starts_at->copy()->startOfDay()), 7) + 1,
            'status' => $session->status,
            'day_of_week' => $session->starts_at->dayOfWeekIso,
            'start_time' => $session->starts_at->format('H:i'),
            'end_time' => $session->ends_at->format('H:i'),
            'class_code' => $class->class_code,
            'class_type' => $class->class_type,
            'course_code' => $course->code,
            'course_name' => $course->name,
            'tutor_name' => $class->tutor?->name,
            'venue_code' => ($session->venue ?? $slot->venue)->code,
            'replacement_for_session_id' => $session->replacement_for_session_id,
        ];
    }

    public function lock(Request $request): JsonResponse
    {
        $input = $request->validate(['slot_id' => ['required', 'integer', 'min:1']]);
        $slot = TimetableSlot::with('timetable')->findOrFail($input['slot_id']);
        DB::transaction(function () use ($slot): void {
            AcademicTerm::whereKey($slot->timetable->academic_term_id)->lockForUpdate()->firstOrFail();
            $current = TimetableSlot::with('timetable')->findOrFail($slot->id);
            abort_unless($current->timetable->status === 'draft', 409, 'Only draft slots can be locked.');
            $current->update(['is_locked' => true]);
        });

        return response()->json(['message' => 'Timetable slot locked.', 'slot_id' => $slot->id, 'is_locked' => true]);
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
