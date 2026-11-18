<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Models\TeachingClass;
use App\Models\Venue;

/** Data for one proposed weekly placement; it does not validate or save anything. */
class TimetableContext
{
    private ?array $groupSchedule = null;

    /** @param list<array{TeachingClass, int, int, int, bool}> $existingPlacements */
    public function __construct(
        public readonly TeachingClass $class,
        public readonly Venue $venue,
        public readonly int $termId,
        public readonly int $day,
        public readonly int $startMinute,
        public readonly array $existingPlacements = [],
    ) {}

    /** Return teaching intervals for the candidate's groups on this day. */
    public function groupIntervals(): array
    {
        $this->collectGroupSchedule();
        return $this->groupSchedule['intervals'];
    }

    /** Return the lecture count per participating group, including this candidate. */
    public function lectureCounts(): array
    {
        $this->collectGroupSchedule();
        return $this->groupSchedule['lectures'];
    }

    /** Count actual teaching minutes; gaps are not teaching hours. */
    public function groupMinutes(): array
    {
        return array_map(fn ($intervals) => array_sum(array_map(fn ($interval) => $interval[1] - $interval[0], $intervals)),
            $this->groupIntervals());
    }

    /** Derive the common data once per candidate; backtracking uses a new context. */
    private function collectGroupSchedule(): void
    {
        if ($this->groupSchedule !== null) {
            return;
        }
        $intervals = array_fill_keys($this->class->academicGroups->modelKeys(),
            [[$this->startMinute, $this->startMinute + $this->class->duration_minutes]]);
        $lectures = array_fill_keys(array_keys($intervals), (int) ($this->class->class_type === 'lecture'));
        foreach ($this->existingPlacements as [$other, $venueId, $day, $start]) {
            if ($day !== $this->day) {
                continue;
            }
            foreach ($other->academicGroups->modelKeys() as $groupId) {
                if (isset($intervals[$groupId])) {
                    $intervals[$groupId][] = [$start, $start + $other->duration_minutes];
                    $lectures[$groupId] += (int) ($other->class_type === 'lecture');
                }
            }
        }
        $this->groupSchedule = ['intervals' => $intervals, 'lectures' => $lectures];
    }
}
