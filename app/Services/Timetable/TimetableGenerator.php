<?php

namespace App\Services\Timetable;

use App\Exceptions\TimetableGenerationException;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\TeacherPreference;
use App\Models\TeachingClass;
use App\Models\Timetable;
use App\Models\Venue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class TimetableGenerator
{
    public function __construct(
        private readonly TimetableConflictChecker $checker,
        private readonly CourseStaffAssignment $staff,
    ) {}

    /*

    guide and examples on all terms:
    - term_code: 202701
    - academic_level_code: RSD2S3
    - course_offering_code: 202701-BMCS2053
    - class_code: BMCS2063-T-RSD2S3G1
    - group_code: RSD2S3G1

    */

    public function generate(string $termCode, ?string $academicLevel = null): Timetable
    {
        try {
            // Save the version and its slots together. Any failure rolls back the draft.
            $draft = DB::transaction(fn () => $this->buildDraft($termCode, $academicLevel));
        } catch (TimetableGenerationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw $exception;
        }
        return $draft;
    }

    private function buildDraft(string $termCode, ?string $academicLevel): Timetable
    {
        $checker = $this->checker;
        // lock the term to prevent concurrent timetable generation for the same term
        $term = AcademicTerm::where('code', $termCode)->lockForUpdate()->first();
        if ($term === null) {
            throw new TimetableGenerationException('invalid_input', 'Academic term was not found.');
        }
        // join class, group, level, programme, and course tables to get all classes for the term
        // prevent N+1 queries by eager loading related models
        $classes = TeachingClass::with([
            'academicGroups.students', 'academicGroups.academicLevel.programme',
            'courseOffering.academicLevels', 'courseOffering.course.eligibleTeachers', 'teacher.teacherAvailabilities',
        ])->whereHas('courseOffering', fn ($query) => $query->where('academic_term_id', $term->id))
            ->orderBy('id')->get()->keyBy('id');
        if ($classes->isEmpty()) {
            throw new TimetableGenerationException('invalid_input', 'This academic term has no classes.');
        }

        $levelId = $academicLevel === null ? null : $this->resolveLevel($academicLevel);
        // Scope by actual class groups. A shared lecture is selected by either participating level.
        $selected = $levelId === null ? $classes : $classes->filter(fn ($class) =>
            $class->academicGroups->contains('academic_level_id', $levelId));
        if ($selected->isEmpty()) {
            throw new TimetableGenerationException('invalid_input', "No classes for {$academicLevel} in term {$termCode}.");
        }

        // Check the full staffing plan for each selected offering, including shared courses.
        foreach ($classes->whereIn('course_offering_id', $selected->pluck('course_offering_id'))->groupBy('course_offering_id') as $offeringClasses) {
            $offering = $offeringClasses->first()->courseOffering;
            
            // call readinessIssue to check if the offering is ready to be scheduled
            // each offering (or class) must have a complete staffing plan and all classes must have eligible teachers assigned
            if (($issue = $this->staff->readinessIssue($offering, $offeringClasses)) !== null) {
                throw new TimetableGenerationException('invalid_input', "{$offering->offering_code}: {$issue}", $offeringClasses->first()->id);
            }
        }

        $venues = Venue::orderBy('id')->get()->keyBy('id');
        // get teacher's preferences on days and periods
        $preferences = TeacherPreference::where('academic_term_id', $term->id)
            ->whereIn('teacher_id', $selected->pluck('teacher_id')->unique()->values())
            ->get()->groupBy('teacher_id');
        $drafts = Timetable::where('academic_term_id', $term->id);

        // clone the previous draft to preserve locked slots and shared lectures for the same term
        $previous = (clone $drafts)->where('status', 'draft')->latest('version')->first();
        $placed = [];
        $fixedCounts = [];

        // additional feature: can lock slot and regenerate
        // prioritize locked slots and shared lectures for the same term, then fill in the remaining classes
        // check if slot is manually locked 
        $previousSlots = $previous?->timetableSlots()->orderBy('id')->get() ?? [];
        foreach ($previousSlots as $slot) {
            $class = $classes->get($slot->class_id);

            // if class is locked or another level shares the slot, then keep this slot in new draft
            // another level share same slot eg: RSD2S3 and RIS2S3 shares same BACS2053 lecture
            // when locking one level's lecture, the other level's lecture should also be locked
            $keep = $slot->is_locked || ($levelId !== null && (
                ! $selected->has($slot->class_id)
                || $class?->academicGroups->contains(fn ($group) => $group->academic_level_id !== $levelId)
            ));
            if (! $keep) {
                continue;
            }

            $venue = $venues->get($slot->venue_id);
            [$hour, $minute] = explode(':', $slot->start_time);
            $start = (int) $hour * 60 + (int) $minute;

            // check if the locked slot is still valid with the current rules, otherwise throw an exception
            if ($class === null || $venue === null || $slot->start_time !== $this->clock($start)
                || $slot->end_time !== $this->clock($start + $class->duration_minutes)
                || $checker->classIssue($class, $term->id) || $checker->venueIssue($class, $venue)
                || $checker->timeIssue($class, $slot->day_of_week, $start)
                || ! $this->fits($checker, $placed, $class, $venue->id, $slot->day_of_week, $start)) {
                throw new TimetableGenerationException('invalid_input', "Preserved slot {$class->class_code} on {$slot->day_of_week} {$slot->start_time} conflicts with the current scheduling rules.");
            }
            $placed[] = [$class, $venue->id, $slot->day_of_week, $start, $slot->is_locked];
            $fixedCounts[$class->id] = ($fixedCounts[$class->id] ?? 0) + 1;
            if ($fixedCounts[$class->id] > $class->sessions_per_week) {
                throw new TimetableGenerationException('invalid_input', "{$class->class_code} has too many preserved slots.");
            }
        }

        // fill in the remaining classes with available slots
        $meetings = [];
        foreach ($selected as $class) {
            $issue = $checker->classIssue($class, $term->id);
            if ($issue !== null) {
                throw new TimetableGenerationException('invalid_input', "{$class->class_code}: {$issue}");
            }
            // calculate how many sessions are remaining to be scheduled for this class
            $remaining = $class->sessions_per_week - ($fixedCounts[$class->id] ?? 0);
            if ($remaining === 0) {
                continue;
            }
            // filter rooms and times before testing combinations against existing reservations
            // only consider rooms that match the class's required venue type and have enough capacity for the students in the class
            $roomIds = $venues->filter(fn ($venue) => $checker->venueIssue($class, $venue) === null)->keys();
            $candidates = [];
            foreach (config('timetable.days') as $day) {
                foreach (range(config('timetable.start_minute'), config('timetable.end_minute') - 1, config('timetable.interval_minutes')) as $start) {
                    if ($checker->timeIssue($class, $day, $start) !== null) {
                        continue;
                    }
                    foreach ($roomIds as $roomId) {
                        if ($this->fits($checker, $placed, $class, $roomId, $day, $start)) {
                            $candidates[] = [$roomId, $day, $start];
                        }
                    }
                }
            }
            if ($candidates === []) {
                throw new TimetableGenerationException('unschedulable', "{$class->class_code}: no slot fits the venue, teacher availability, preserved slots and group teaching limits.", $class->id);
            }
            // check if teacher has preferences for days or periods
            $preference = $this->preferenceRules($class->teacher_id, $preferences->get($class->teacher_id));
            if ($preference !== []) {

            // sort candidates by score, higher score first
            // candidate = [venueId, day, start]
                usort($candidates, fn (array $left, array $right) =>
                    $this->preferenceScore($right, $class->duration_minutes, $preference)
                    <=> $this->preferenceScore($left, $class->duration_minutes, $preference));
            }

            // meetings = [class, candidates] for each remaining session of the class
            for ($i = 1; $i <= $remaining; $i++) {
                $meetings[] = [$class, $candidates];
            }
        }

        // sort meetings by the number of candidate slots, then by class duration
        // prioritizes classes with fewer options and longer durations, which are harder to place
        usort($meetings, fn ($left, $right) => count($left[1]) <=> count($right[1])
            ?: $right[0]->duration_minutes <=> $left[0]->duration_minutes);

        $attempts = 0;
        $limit = max(1, (int) config('timetable.search_limit'));
        $blockedClass = null;
        if (! $this->place($checker, $meetings, 0, $placed, $attempts, $limit, $blockedClass)) {
            $classCode = $blockedClass?->class_code ?? 'the remaining classes';
            $status = $attempts >= $limit ? 'search_limit_reached' : 'unschedulable';
            $reason = $attempts >= $limit ? 'Search limit reached' : 'No conflict-free placement exists';
            throw new TimetableGenerationException($status, "{$reason}. Blocked while placing {$classCode}; review availability, preserved slots and the daily group limits and mandatory breaks.", $blockedClass?->id);
        }

        // Write a version only after every meeting in this operation has a place.
        $draft = Timetable::create([
            'academic_term_id' => $term->id,
            'version' => ((int) $drafts->max('version')) + 1,
            'status' => 'draft',
        ]);
        foreach ($placed as [$class, $venueId, $day, $start, $locked]) {
            $draft->timetableSlots()->create([
                'class_id' => $class->id,
                'venue_id' => $venueId,
                'day_of_week' => $day,
                'start_time' => $this->clock($start),
                'end_time' => $this->clock($start + $class->duration_minutes),
                'is_locked' => $locked,
            ]);
        }

        return $draft;
    }

    private function resolveLevel(string $code): int
    {
        // academic level code = programme code + year number + S + semester number, e.g., RSD2S3
        $levels = AcademicLevel::with('programme')->get()->filter(fn ($level) =>
            strtoupper($level->programme->code.$level->year_number.'S'.$level->semester_number) === strtoupper($code));
        if ($levels->count() !== 1) {
            throw new TimetableGenerationException('invalid_input', "Academic level {$code} was not found or is ambiguous. Use a code such as RSD2S3.");
        }

        $level = $levels->sole();
        return $level->id;
    }

    private function place(TimetableConflictChecker $checker, array $meetings, int $index, array &$placed, int &$attempts, int $limit, ?TeachingClass &$blockedClass): bool
    {
        if ($index === count($meetings)) {
            return true;
        }
        [$class, $candidates] = $meetings[$index];
        foreach ($candidates as [$venueId, $day, $start]) {
            if ($attempts >= $limit) {
                return false;
            }
            $attempts++;
            if (! $this->fits($checker, $placed, $class, $venueId, $day, $start)) {
                $blockedClass = $class;
                continue;
            }
            // Try this slot in memory. If a later meeting cannot fit, release it and retry.
            $placed[] = [$class, $venueId, $day, $start, false];
            if ($this->place($checker, $meetings, $index + 1, $placed, $attempts, $limit, $blockedClass)) {
                return true;
            }
            array_pop($placed);
        }

        return false;
    }

    private function fits(TimetableConflictChecker $checker, array $placed, TeachingClass $class, int $venueId, int $day, int $start): bool
    {
        // select groups that are attending this class (shared lectures have multiple groups)
        $groupIntervals = array_fill_keys($class->academicGroups->modelKeys(), [[$start, $start + $class->duration_minutes]]);

        // count the number of lectures for each group on the same day to ensure no group exceeds two lectures per day
        $lectureCounts = array_fill_keys(array_keys($groupIntervals), (int) ($class->class_type === 'lecture'));

        foreach ($placed as [$other, $otherVenue, $otherDay, $otherStart]) {
            if ($day !== $otherDay) {
                continue;
            }
            if ($checker->overlapIssue($class, $venueId, $day, $start, $other, $otherVenue, $otherDay, $otherStart) !== null) { 
                return false;
            }
            // Collect each group's full day, including shared lectures and preserved slots.
            foreach ($other->academicGroups->modelKeys() as $groupId) {
                if (isset($groupIntervals[$groupId])) {
                    $groupIntervals[$groupId][] = [$otherStart, $otherStart + $other->duration_minutes];
                    $lectureCounts[$groupId] += (int) ($other->class_type === 'lecture');
                }
            }
        }

        return $checker->groupDayIssue($groupIntervals, $lectureCounts) === null;
    }

    private function preferenceRules(int $teacherId, ?Collection $rows): array
    {
        if ($rows === null) {
            return config("timetable.teacher_preferences.{$teacherId}", []);
        }

        $rules = [];
        foreach ($rows as $row) {
            if ($row->start_time === null && $row->end_time === null && $row->day_of_week !== null) {
                $rules['days'][] = $row->day_of_week;
                continue;
            }
            if ($row->start_time === null || $row->end_time === null) {
                continue;
            }
            $start = $this->minuteOfDay($row->start_time);
            $end = $this->minuteOfDay($row->end_time);
            if ($start >= $end) {
                continue;
            }
            if ($row->day_of_week === null) {
                $rules['periods'][] = [$start, $end];
            } else {
                $rules['day_periods'][] = [$row->day_of_week, $start, $end];
            }
        }

        return $rules;
    }

    private function minuteOfDay(string $time): float
    {
        $parts = explode(':', $time);

        return (int) $parts[0] * 60 + (int) $parts[1] + (int) ($parts[2] ?? 0) / 60;
    }

    /**
     * Score system to determine how well a candidate slot matches the teacher's preferences.
     * day + time preference = 2 points, 
     * day-only preference = 1 point,
     * time-only preference = 1 point.
     */
    private function preferenceScore(array $candidate, int $duration, array $preference): int
    {
        [, $day, $start] = $candidate;
        // A day-and-time preference only applies when both parts match.
        foreach ($preference['day_periods'] ?? [] as [$preferredDay, $from, $until]) {
            if ($day === $preferredDay && $start >= $from && $start + $duration <= $until) {
                return 2;
            }
        }

        $score = (int) in_array($day, $preference['days'] ?? [], true);
        foreach ($preference['periods'] ?? [] as [$from, $until]) {
            if ($start >= $from && $start + $duration <= $until) {
                return $score + 1;
            }
        }

        return $score;
    }

    private function clock(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }
}
