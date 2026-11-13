<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AcademicGroup;
use App\Models\AcademicTerm;
use App\Models\Timetable;
use App\Models\TimetableSlot;
use App\Models\Tutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TimetableApiController extends Controller
{
    /** Filter versions and slots using the authenticated account's own profile. */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'term' => ['sometimes', 'required', 'string', 'max:30', 'exists:academic_terms,code'],
            'academic_group' => ['sometimes', 'required', 'string', 'max:60', 'prohibits:tutor'],
            'tutor' => ['sometimes', 'required', 'string', 'max:30'],
            'state' => ['sometimes', 'in:draft,active,archived'],
        ]);
        $user = $request->user();
        $admin = $user->role === UserRole::Admin;
        abort_unless($admin || in_array($user->role, [UserRole::Student, UserRole::Tutor], true), 403);
        abort_if(! $admin && isset($input['state']) && $input['state'] !== 'active', 403);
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
                && (! isset($input['tutor']) || $input['tutor'] === $tutor->staff_number), 403);
            $tutorId = $tutor->id;
        } elseif (isset($input['tutor'])) {
            abort_unless($admin, 403);
            $tutorId = Tutor::where('staff_number', $input['tutor'])->firstOrFail()->id;
        }

        if ($user->role === UserRole::Student || isset($input['academic_group'])) {
            $groups = AcademicGroup::with('academicLevel.programme');
            if (! $admin) {
                $student = $user->student;
                abort_unless($student, 403);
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

                    return strtoupper($level->programme->code.$level->year_number.'S'.$level->semester_number.'G'.$group->group_number) === $code;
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
        $items = $query->with(['timetableSlots' => function ($slots) use ($scope): void {
            $scope($slots);
            $slots->with(['class.courseOffering.course', 'class.tutor:id,name,staff_number', 'venue'])
                ->orderBy('day_of_week')->orderBy('start_time');
        }])->orderByDesc('academic_term_id')->orderByDesc('version')->get()->map(fn (Timetable $timetable) => [
            'id' => $timetable->id,
            'term' => $timetable->academicTerm->code,
            'version' => $timetable->version,
            'state' => $timetable->status === 'published' ? 'active' : $timetable->status,
            'slots' => $timetable->timetableSlots,
        ]);

        return response()->json(['message' => 'Timetables retrieved successfully.', 'timetables' => $items]);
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

    public function status(Request $request): JsonResponse
    {
        $input = $request->validate([
            'timetable_id' => ['required', 'integer', 'min:1'],
            'state' => ['required', 'in:draft,active,archived'],
        ]);
        $timetable = Timetable::findOrFail($input['timetable_id']);
        DB::transaction(function () use ($timetable, $input): void {
            AcademicTerm::whereKey($timetable->academic_term_id)->lockForUpdate()->firstOrFail();
            $current = Timetable::findOrFail($timetable->id);
            if ($input['state'] === 'active') {
                // Scoped drafts cannot become visible until every class has all its meetings.
                $required = \App\Models\TeachingClass::whereHas('courseOffering',
                    fn ($offerings) => $offerings->where('academic_term_id', $current->academic_term_id))
                    ->pluck('sessions_per_week', 'id')->sortKeys()->all();
                $scheduled = $current->timetableSlots()->pluck('class_id')->countBy()->sortKeys()->all();
                abort_if($required === [] || $required !== $scheduled, 409, 'Only a complete timetable can be activated.');
                Timetable::where('academic_term_id', $current->academic_term_id)->where('status', 'published')
                    ->whereKeyNot($current->id)->update(['status' => 'archived']);
            }
            $current->update(['status' => $this->storedStatus($input['state'])]);
        });

        return response()->json(['message' => 'Timetable state updated.', 'timetable_id' => $timetable->id, 'state' => $input['state']]);
    }

    private function storedStatus(string $state): string
    {
        return $state === 'active' ? 'published' : $state;
    }
}
