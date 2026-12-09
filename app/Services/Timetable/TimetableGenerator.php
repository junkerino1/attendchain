<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Support\AcademicCode;

use App\Exceptions\TimetableGenerationException;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\TutorPreference;
use App\Models\TeachingClass;
use App\Models\Timetable;
use App\Models\Venue;
use App\Patterns\Chain\Pipelines\GenerateTimetablePipeline;
use App\Services\Timetable\Constraints\ClassValidation;
use App\Services\Timetable\Constraints\TutorValidation;
use App\Services\Timetable\Constraints\VenueValidation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TimetableGenerator
{
    public function __construct(
        private readonly CourseStaffAssignment $staff,
        private readonly CourseOfferingSetup $offeringSetup,
        private readonly GenerateTimetablePipeline $pipeline,
        private readonly ClassValidation $classValidation,
        private readonly TutorValidation $tutorValidation,
        private readonly VenueValidation $venueValidation,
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
        // Extend PHP's timer only for generation, including candidate preparation.
        // This is separate from search_limit, which counts backtracking attempts.
        $previousLimit = (int) ini_get('max_execution_time');
        set_time_limit(max(0, (int) config('timetable.max_execution_seconds', 900)));

        try {
            // Save the version and its slots together. Any failure rolls back the draft.
            return DB::transaction(fn () => $this->buildDraft($termCode, $academicLevel));
        } finally {
            // Restore the setting after success or a normal exception, including in workers.
            set_time_limit($previousLimit);
        }
    }

    private function buildDraft(string $termCode, ?string $academicLevel): Timetable
    {
        // lock the term to prevent concurrent timetable generation for the same term
        $term = AcademicTerm::where('code', $termCode)->lockForUpdate()->first();
        if ($term === null) {
            throw new TimetableGenerationException('invalid_input', 'Academic term was not found.');
        }

        $levelId = $academicLevel === null ? null : $this->resolveLevel($academicLevel);

        try {
            $this->offeringSetup->ensureForTerm($term, $levelId, $this->staff);
        } catch (ValidationException $exception) {
            throw new TimetableGenerationException('invalid_input', $exception->getMessage());
        } catch (HttpExceptionInterface $exception) {
            throw new TimetableGenerationException($exception->getStatusCode() === 409 ? 'conflict' : 'invalid_input', $exception->getMessage());
        }

        // join class, group, level, programme, and course tables to get all classes for the term
        // prevent N+1 queries by eager loading related models
        $classes = TeachingClass::with([
            'academicGroups.students', 'academicGroups.academicLevel.programme',
            'courseOffering.academicLevels', 'courseOffering.course.eligibletutors', 'tutor.tutorAvailabilities',
        ])->whereHas('courseOffering', fn ($query) => $query->where('academic_term_id', $term->id))
            ->orderBy('id')->get()->keyBy('id');
        if ($classes->isEmpty()) {
            throw new TimetableGenerationException('invalid_input', 'This academic term has no classes.');
        }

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
            // each offering (or class) must have a complete staffing plan and all classes must have eligible tutors assigned
            if (($issue = $this->staff->readinessIssue($offering, $offeringClasses)) !== null) {
                throw new TimetableGenerationException('invalid_input', "{$offering->offering_code}: {$issue}", $offeringClasses->first()->id);
            }
        }

        $venues = Venue::orderBy('id')->get()->keyBy('id');
        // get tutor's preferences on days and periods
        $preferences = TutorPreference::where('academic_term_id', $term->id)
            ->whereIn('tutor_id', $selected->pluck('tutor_id')->unique()->values())
            ->get()->groupBy('tutor_id');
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
                || ! $this->fits($placed, $class, $venue, $slot->day_of_week, $start)) {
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
            $issue = $this->classValidation->validateClass($class, $term->id);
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
            $roomIds = $venues->filter(fn ($venue) => $this->venueValidation->validateVenue($class, $venue) === null)->keys();
            $candidates = [];
            foreach (config('timetable.days') as $day) {
                foreach (range(config('timetable.start_minute'), config('timetable.end_minute') - 1, config('timetable.interval_minutes')) as $start) {
                    if ($this->tutorValidation->validateTime($class, $day, $start) !== null) {
                        continue;
                    }
                    foreach ($roomIds as $roomId) {
                        if ($this->fits($placed, $class, $venues->get($roomId), $day, $start)) {
                            $candidates[] = [$roomId, $day, $start];
                        }
                    }
                }
            }
            if ($candidates === []) {
                throw new TimetableGenerationException('unschedulable', "{$class->class_code}: no slot fits the venue, tutor availability, preserved slots and group teaching limits.", $class->id);
            }
            // check if tutor has preferences for days or periods
            $preference = $this->preferenceRules($class->tutor_id, $preferences->get($class->tutor_id));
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
        if (! $this->place($venues, $meetings, 0, $placed, $attempts, $limit, $blockedClass)) {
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
            strtoupper(AcademicCode::forLevel($level)) === strtoupper($code));
        if ($levels->count() !== 1) {
            throw new TimetableGenerationException('invalid_input', "Academic level {$code} was not found or is ambiguous. Use a code such as RSD2S3.");
        }

        $level = $levels->sole();
        return $level->id;
    }

    private function place(Collection $venues, array $meetings, int $index, array &$placed, int &$attempts, int $limit, ?TeachingClass &$blockedClass): bool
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
            if (! $this->fits($placed, $class, $venues->get($venueId), $day, $start)) {
                $blockedClass = $class;
                continue;
            }
            // Try this slot in memory. If a later meeting cannot fit, release it and retry.
            $placed[] = [$class, $venueId, $day, $start, false];
            if ($this->place($venues, $meetings, $index + 1, $placed, $attempts, $limit, $blockedClass)) {
                return true;
            }
            array_pop($placed);
        }

        return false;
    }

    /** Validate the candidate before accepting it provisionally in the backtracking search. */
    private function fits(array $placed, TeachingClass $class, Venue $venue, int $day, int $start): bool
    {
        $context = new TimetableContext($class, $venue,
            $class->courseOffering->academic_term_id, $day, $start, $placed);

        return $this->pipeline->validate($context) === null;
    }

    private function preferenceRules(int $tutorId, ?Collection $rows): array
    {
        if ($rows === null) {
            return config("timetable.tutor_preferences.{$tutorId}", []);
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
     * Score system to determine how well a candidate slot matches the tutor's preferences.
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
