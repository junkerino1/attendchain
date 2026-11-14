<?php

namespace App\Services;

use App\Models\AcademicHoliday;
use App\Models\ClassSession;
use App\Models\Venue;
use App\Models\VenueUnavailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ReplacementConflictService
{
    public function __construct(private readonly TimetableConflictChecker $checker) {}

    /** Load every actual booking for this date, including bookings from other terms. */
    public function bookings(CarbonImmutable $day): Collection
    {
        return ClassSession::where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $day->addDay()->startOfDay()->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $day->startOfDay()->format('Y-m-d H:i:s'))
            ->with('timetableSlot.class.academicGroups')->get();
    }

    /** Check one candidate against actual lessons and the normal teaching constraints. */
    public function issue(ClassSession $original, Venue $venue, CarbonImmutable $start, Collection $bookings): ?string
    {
        $class = $original->timetableSlot->class;
        $term = $original->timetableSlot->timetable->academicTerm;
        $end = $start->addMinutes($class->duration_minutes);
        if ($start->lte(now()) || $start->lt($original->starts_at) || $start->toDateString() < $term->start_date->toDateString()
            || $end->toDateString() > $term->end_date->toDateString() || $end->toDateString() !== $start->toDateString()
            || $start->second !== 0) {
            return 'Choose a future time within the same term, after the original lesson.';
        }
        $issue = $this->checker->classIssue($class, $term->id)
            ?? $this->checker->venueIssue($class, $venue)
            ?? $this->checker->timeIssue($class, $start->dayOfWeekIso, $start->hour * 60 + $start->minute);
        if ($issue !== null) return $issue;
        if (AcademicHoliday::where('academic_term_id', $term->id)->whereDate('date', $start->toDateString())->exists()) {
            return 'This date is a holiday.';
        }
        if (VenueUnavailability::where('venue_id', $venue->id)
            ->where('starts_at', '<', $end->format('Y-m-d H:i:s'))->where('ends_at', '>', $start->format('Y-m-d H:i:s'))->exists()) {
            return 'The venue is closed during this time.';
        }
        $minute = $start->hour * 60 + $start->minute;
        $intervals = array_fill_keys($class->academicGroups->modelKeys(), [[$minute, $minute + $class->duration_minutes]]);
        $lectures = array_fill_keys(array_keys($intervals), (int) ($class->class_type === 'lecture'));
        foreach ($bookings as $session) {
            $other = $session->timetableSlot->class;
            $overlap = $session->starts_at->lt($end) && $start->lt($session->ends_at);
            $otherVenue = $session->venue_id ?? $session->timetableSlot->venue_id;
            $shared = array_intersect(array_keys($intervals), $other->academicGroups->modelKeys());
            if ($overlap && ($other->tutor_id === $class->tutor_id || $otherVenue === $venue->id || $shared !== [])) {
                return 'The tutor, venue or participating group already has a class.';
            }
            // Use actual session durations. A replacement is a booking too.
            $from = $session->starts_at->hour * 60 + $session->starts_at->minute;
            $until = $from + (int) $session->starts_at->diffInMinutes($session->ends_at);
            foreach ($shared as $groupId) {
                $intervals[$groupId][] = [$from, $until];
                $lectures[$groupId] += (int) ($other->class_type === 'lecture');
            }
        }

        return $this->checker->groupDayIssue($intervals, $lectures);
    }
}
