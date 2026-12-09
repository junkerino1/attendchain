<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Models\ClassSession;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Adapt actual dated sessions to the same lecture/break/hour components as weekly generation. */
class DatedTimetableContext extends TimetableContext
{
    public readonly CarbonImmutable $end;
    private ?array $datedSchedule = null;

    public function __construct(
        public readonly ClassSession $original,
        Venue $venue,
        public readonly CarbonImmutable $start,
        private readonly Collection $bookings,
        ?int $durationMinutes = null,
        public readonly ?Collection $holidays = null,
        public readonly ?Collection $venueClosures = null,
    ) {
        $class = $original->timetableSlot->class;
        // Search may replace a dated occurrence whose duration differs from its weekly template.
        // Adapt a clone for all shared rules without changing or saving the original class.
        if ($durationMinutes !== null) {
            $class = clone $class;
            $class->duration_minutes = $durationMinutes;
        }
        $term = $original->timetableSlot->timetable->academicTerm;
        parent::__construct($class, $venue, $term->id, $start->dayOfWeekIso, $start->hour * 60 + $start->minute);
        $this->end = $start->addMinutes($class->duration_minutes);
    }

    /** Cancelled sessions do not reserve resources; ignore sessions outside this date. */
    public function activeBookings(): Collection
    {
        $dayStart = $this->start->startOfDay();
        $dayEnd = $dayStart->addDay();
        return $this->bookings->filter(fn (ClassSession $session) => $session->status !== 'cancelled'
            && $session->starts_at->lt($dayEnd) && $session->ends_at->gt($dayStart));
    }

    public function groupIntervals(): array
    {
        $this->collectDatedSchedule();
        return $this->datedSchedule['intervals'];
    }

    public function lectureCounts(): array
    {
        $this->collectDatedSchedule();
        return $this->datedSchedule['lectures'];
    }

    /** Actual session durations and venue overrides must never be replaced by recurring slot data. */
    private function collectDatedSchedule(): void
    {
        if ($this->datedSchedule !== null) return;
        $intervals = array_fill_keys($this->class->academicGroups->modelKeys(),
            [[$this->startMinute, $this->startMinute + $this->class->duration_minutes]]);
        $lectures = array_fill_keys(array_keys($intervals), (int) ($this->class->class_type === 'lecture'));
        $dayStart = $this->start->startOfDay();
        foreach ($this->activeBookings() as $session) {
            $other = $session->timetableSlot->class;
            $from = max(0, (int) $dayStart->diffInMinutes($session->starts_at, false));
            $until = min(24 * 60, (int) $dayStart->diffInMinutes($session->ends_at, false));
            foreach (array_intersect(array_keys($intervals), $other->academicGroups->modelKeys()) as $groupId) {
                $intervals[$groupId][] = [$from, $until];
                $lectures[$groupId] += (int) ($other->class_type === 'lecture');
            }
        }
        $this->datedSchedule = ['intervals' => $intervals, 'lectures' => $lectures];
    }
}
