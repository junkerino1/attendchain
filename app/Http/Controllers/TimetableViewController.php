<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\Timetable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimetableViewController extends Controller
{
    /** Apply the term, level, and group filters and build the weekly timetable grid. */
    public function __invoke(Request $request): JsonResponse
    {
        $terms = AcademicTerm::orderByDesc('start_date')->orderBy('code')->get();
        $term = $terms->firstWhere('code', $request->query('term')) ?? $terms->first();
        $levels = collect();
        $groups = collect();
        $level = $group = $draft = null;
        $cells = [];
        $dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        $days = array_intersect_key($dayNames, array_flip(config('timetable.days')));
        $boundaries = range(config('timetable.start_minute'), config('timetable.end_minute'), config('timetable.interval_minutes'));
        $boundaries[] = config('timetable.end_minute');

        if ($term !== null) {
            $levels = AcademicLevel::with('programme')
                ->whereHas('academicGroups', fn ($query) => $query->where('academic_term_id', $term->id))
                ->get()->sortBy(fn ($level) => [$level->programme->code, $level->year_number, $level->semester_number]);
            $level = $levels->firstWhere('id', $request->query('level')) ?? $levels->first();
            if ($level !== null) {
                $groups = AcademicGroup::with('cohort')
                    ->where('academic_term_id', $term->id)
                    ->where('academic_level_id', $level->id)
                    ->orderBy('group_number')->orderBy('cohort_id')->get();
                $group = $groups->firstWhere('id', $request->query('group')) ?? $groups->first();
            }

            $draft = Timetable::where('academic_term_id', $term->id)
                ->whereIn('status', ['draft', 'published'])->latest('version')->first();
        }

        if ($draft !== null && $group !== null) {
            $slots = $draft->timetableSlots()
                ->whereHas('class.academicGroups', fn ($query) => $query->whereKey($group->id))
                ->with(['class.courseOffering.course', 'venue'])
                ->orderBy('day_of_week')->orderBy('start_time')->get();

            // Include real slot boundaries so classes span the right number of rows,
            // even if their duration is not a multiple of the configured interval.
            foreach ($slots as $slot) {
                $start = $this->minute($slot->start_time);
                $end = $this->minute($slot->end_time);
                $day = $slot->day_of_week;
                if ($end <= $start || ! isset($dayNames[$day])) {
                    continue;
                }
                $boundaries[] = $start;
                $boundaries[] = $end;
                $days[$day] ??= $dayNames[$day];
                $cells[$day][$start] = ['slot' => $slot, 'end' => $end];
            }
        }

        $boundaries = array_unique($boundaries);
        sort($boundaries);
        ksort($days);
        $rowIndex = array_flip($boundaries);
        $rows = [];
        $busyUntil = [];
        foreach (array_slice($boundaries, 0, -1) as $start) {
            $row = [];
            foreach ($days as $day => $name) {
                if (($busyUntil[$day] ?? 0) > $start) {
                    continue; // A cell from a previous row already covers this interval.
                }
                $cell = $cells[$day][$start] ?? null;
                $row[$day] = $cell;
                if ($cell !== null) {
                    $row[$day]['span'] = $rowIndex[$cell['end']] - $rowIndex[$start];
                    $busyUntil[$day] = $cell['end'];
                }
            }
            $rows[$start] = $row;
        }

        return response()->json(['message' => 'Timetable retrieved successfully.'] + compact('terms', 'term', 'levels', 'level', 'groups', 'group', 'draft', 'days', 'rows', 'cells'));
    }

    /** Convert a stored time to minutes after midnight for positioning grid cells. */
    private function minute(string $time): int
    {
        [$hour, $minute] = explode(':', $time);

        return (int) $hour * 60 + (int) $minute;
    }
}
