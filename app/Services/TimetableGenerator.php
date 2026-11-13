<?php

namespace App\Services;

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

    public function generate(string $termCode, bool $assumeAvailable = false, ?string $academicLevel = null, string $source = 'service'): Timetable
    {
        $audit = TimetableAudit::start($source, $termCode, $academicLevel);
        try {
            // Save the version and its slots together. Any failure rolls back the draft.
            $draft = DB::transaction(fn () => $this->buildDraft($termCode, $assumeAvailable, $academicLevel));
        } catch (TimetableGenerationException $exception) {
            $audit->write($exception->status, [
                'reason' => $exception->getMessage(),
                'class_id' => $exception->classId,
            ]);

            throw $exception;
        } catch (Throwable $exception) {
            $audit->write('failed', ['exception_type' => $exception::class]);

            throw $exception;
        }

        $audit->write('success', [
            'draft_id' => $draft->id,
            'version' => $draft->version,
            'weekly_slots' => $draft->timetableSlots()->count(),
        ]);

        return $draft;
    }

    private function buildDraft(string $termCode, bool $assumeAvailable, ?string $academicLevel): Timetable
    {
        $checker = $this->checker;
        // Serialize generators for the same term so they cannot pick the same version.
        $term = AcademicTerm::where('code', $termCode)->lockForUpdate()->first();
        if ($term === null) {
            throw new TimetableGenerationException('invalid_input', 'Academic term was not found.');
        }
        // Load related records once so testing candidates does not query the database.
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
            if (($issue = $this->staff->readinessIssue($offering, $offeringClasses)) !== null) {
                throw new TimetableGenerationException('invalid_input', "{$offering->offering_code}: {$issue}", $offeringClasses->first()->id);
            }
        }

        $venues = Venue::orderBy('id')->get()->keyBy('id');
        // Load preferences once per term, before enumerating candidate placements.
        $preferences = TeacherPreference::where('academic_term_id', $term->id)
            ->whereIn('teacher_id', $selected->pluck('teacher_id')->unique()->values())
            ->get()->groupBy('teacher_id');
        $drafts = Timetable::where('academic_term_id', $term->id);
        $previous = (clone $drafts)->where('status', 'draft')->latest('version')->first();
        $placed = [];
        $fixedCounts = [];
        // On a scoped run, other levels' slots and existing shared lectures stay fixed
        // without converting them into manual locks.
        $previousSlots = $previous?->timetableSlots()->orderBy('id')->get() ?? [];
        foreach ($previousSlots as $slot) {
            $class = $classes->get($slot->class_id);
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
            if ($class === null || $venue === null || $slot->start_time !== $this->clock($start)
                || $slot->end_time !== $this->clock($start + $class->duration_minutes)
                || $checker->classIssue($class, $term->id) || $checker->venueIssue($class, $venue)
                || $checker->timeIssue($class, $slot->day_of_week, $start, $assumeAvailable)
                || ! $this->fits($checker, $placed, $class, $venue->id, $slot->day_of_week, $start)) {
                throw new TimetableGenerationException('invalid_input', "Preserved slot #{$slot->id} conflicts with the current scheduling rules.");
            }
            $placed[] = [$class, $venue->id, $slot->day_of_week, $start, $slot->is_locked];
            $fixedCounts[$class->id] = ($fixedCounts[$class->id] ?? 0) + 1;
            if ($fixedCounts[$class->id] > $class->sessions_per_week) {
                throw new TimetableGenerationException('invalid_input', "{$class->class_code} has too many preserved slots.");
            }
        }

        $meetings = [];
        foreach ($selected as $class) {
            $issue = $checker->classIssue($class, $term->id);
            if ($issue !== null) {
                throw new TimetableGenerationException('invalid_input', "{$class->class_code}: {$issue}");
            }
            // A preserved slot already counts toward the class's weekly meeting requirement.
            $remaining = $class->sessions_per_week - ($fixedCounts[$class->id] ?? 0);
            if ($remaining === 0) {
                continue;
            }
            // Filter rooms and times before testing combinations against existing reservations.
            $roomIds = $venues->filter(fn ($venue) => $checker->venueIssue($class, $venue) === null)->keys();
            $candidates = [];
            foreach (config('timetable.days') as $day) {
                foreach (range(config('timetable.start_minute'), config('timetable.end_minute') - 1, config('timetable.interval_minutes')) as $start) {
                    if ($checker->timeIssue($class, $day, $start, $assumeAvailable) !== null) {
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
            // Preferences only reorder candidates that already satisfy the hard rules.
            $preference = $this->preferenceRules($class->teacher_id, $preferences->get($class->teacher_id));
            if ($preference !== []) {
                usort($candidates, fn (array $left, array $right) =>
                    $this->preferenceScore($right, $class->duration_minutes, $preference)
                    <=> $this->preferenceScore($left, $class->duration_minutes, $preference));
            }
            foreach (range(1, $remaining) as $meeting) {
                $meetings[] = [$class, $candidates];
            }
        }
        // Try the most constrained meetings first, breaking ties by longer duration.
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
        $groupIntervals = array_fill_keys($class->academicGroups->modelKeys(), [[$start, $start + $class->duration_minutes]]);
        // Count this candidate once for each participating group if it is a lecture.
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
