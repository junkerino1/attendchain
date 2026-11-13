<?php

namespace App\Services;

use App\Models\TeachingClass;
use App\Models\Venue;

class TimetableConflictChecker
{
    private const MAX_GROUP_LECTURES_PER_DAY = 2;
    private const MAX_GROUP_MINUTES_PER_DAY = 6 * 60;
    private const MAX_GROUP_MINUTES_WITHOUT_BREAK = 4 * 60;
    private const MIN_BREAK_MINUTES = 60;

    /** @param array<int, int> $groupMinutes Total teaching minutes per group on the proposed day. */
    public function groupDailyLimitIssue(array $groupMinutes): ?string
    {
        foreach ($groupMinutes as $groupId => $minutes) {
            if ($minutes > self::MAX_GROUP_MINUTES_PER_DAY) {
                return "Academic group #{$groupId} would exceed six hours of classes that day.";
            }
        }

        return null;
    }

    /**
     * @param array<int, list<array{int, int}>> $groupIntervals Same-day start/end minutes per group.
     * @param array<int, int> $lectureCounts Number of lectures per group on that day.
     */
    public function groupDayIssue(array $groupIntervals, array $lectureCounts = []): ?string
    {
        // Tutorial and practical time still counts toward the hours and break rules.
        foreach ($lectureCounts as $groupId => $count) {
            if ($count > self::MAX_GROUP_LECTURES_PER_DAY) {
                return "Academic group #{$groupId} would exceed two lectures that day.";
            }
        }

        $groupMinutes = [];
        foreach ($groupIntervals as $groupId => $intervals) {
            usort($intervals, fn (array $a, array $b) => $a[0] <=> $b[0]);
            $minutesSinceBreak = 0;
            $previousEnd = null;
            $groupMinutes[$groupId] = 0;
            foreach ($intervals as [$start, $end]) {
                // Short gaps do not reset the teaching block, but do not count as class time.
                if ($previousEnd !== null && $start - $previousEnd >= self::MIN_BREAK_MINUTES) {
                    $minutesSinceBreak = 0;
                }
                $minutes = $end - $start;
                $minutesSinceBreak += $minutes;
                $groupMinutes[$groupId] += $minutes;
                if ($minutesSinceBreak > self::MAX_GROUP_MINUTES_WITHOUT_BREAK) {
                    return "Academic group #{$groupId} needs a one-hour break after four hours of classes.";
                }
                $previousEnd = $end;
            }
        }

        return $this->groupDailyLimitIssue($groupMinutes);
    }

    public function classIssue(TeachingClass $class, int $termId): ?string
    {
        $groups = $class->academicGroups;
        $offering = $class->courseOffering;
        if ($offering->academic_term_id !== $termId || $groups->isEmpty()) {
            return 'Class must have participating groups and belong to the timetable term.';
        }
        if ($class->class_type !== 'lecture' && $groups->count() !== 1) {
            return 'A tutorial or practical must have exactly one group.';
        }
        $levelIds = $offering->academicLevels->modelKeys();
        foreach ($groups as $group) {
            if ($group->academic_term_id !== $termId || ! in_array($group->academic_level_id, $levelIds, true)) {
                return 'A participating group is outside the offering term or academic levels.';
            }
        }
        if ($class->duration_minutes < 1 || $class->sessions_per_week < 1) {
            return 'Duration and weekly meeting count must be positive.';
        }

        return $this->groupDayIssue(array_fill_keys($groups->modelKeys(), [[0, $class->duration_minutes]]));
    }

    public function venueIssue(TeachingClass $class, Venue $venue): ?string
    {
        if ($venue->venue_type !== $class->required_venue_type) {
            return 'Venue type does not match the class.';
        }
        // A shared lecture needs enough seats for distinct students from all its groups.
        $students = $class->academicGroups->flatMap(fn ($group) => $group->students->modelKeys())->unique()->count();
        if ($venue->capacity < $students) {
            return "Venue has insufficient capacity for {$students} students.";
        }
        if ($venue->access_type !== 'all') {
            return 'Venue access is restricted.';
        }

        return null;
    }

    public function timeIssue(TeachingClass $class, int $day, int $start, bool $assumeAvailable = false): ?string
    {
        $end = $start + $class->duration_minutes;
        $opens = config('timetable.start_minute');
        $closes = config('timetable.end_minute');
        $interval = config('timetable.interval_minutes');
        if (! in_array($day, config('timetable.days'), true) || $start < $opens || $end > $closes
            || ($start - $opens) % $interval !== 0) {
            return 'Class must fit the configured teaching days, hours and start interval.';
        }
        $windows = $class->teacher->teacherAvailabilities;
        if ($assumeAvailable && $windows->isEmpty()) {
            return null;
        }
        $available = $windows->contains(fn ($window) => $window->day_of_week === $day
            && $this->minutes($window->start_time) <= $start
            && $this->minutes($window->end_time) >= $end);

        return $available ? null : 'Teacher is unavailable for the full class.';
    }

    public function overlapIssue(
        TeachingClass $class, int $venueId, int $day, int $start,
        TeachingClass $other, int $otherVenueId, int $otherDay, int $otherStart,
    ): ?string {
        // A class ending exactly when another begins leaves both slots valid.
        if ($day !== $otherDay || $start >= $otherStart + $other->duration_minutes
            || $otherStart >= $start + $class->duration_minutes) {
            return null;
        }
        if ($class->teacher_id === $other->teacher_id) {
            return 'Teacher is already booked.';
        }
        if ($venueId === $otherVenueId) {
            return 'Venue is already booked.';
        }
        if (array_intersect($class->academicGroups->modelKeys(), $other->academicGroups->modelKeys()) !== []) {
            return 'A participating academic group is already booked.';
        }

        return null;
    }

    private function minutes(string $time): float
    {
        $parts = explode(':', $time);

        return (int) $parts[0] * 60 + (int) $parts[1] + (int) ($parts[2] ?? 0) / 60;
    }
}
