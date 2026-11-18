<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\TimetableContext;
use App\Models\TeachingClass;

/** Require a tutor and check the full class against availability and teaching hours. */
class TutorValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        return $this->validateTime($context->class, $context->day, $context->startMinute);
    }

    /** Check teaching hours and the tutor's availability before choosing a venue. */
    public function validateTime(TeachingClass $class, int $day, int $start): ?string
    {
        if ($class->tutor === null) {
            return 'The class must have an assigned tutor.';
        }
        $end = $start + $class->duration_minutes;
        $opens = config('timetable.start_minute');
        $closes = config('timetable.end_minute');
        $interval = config('timetable.interval_minutes');
        if (! in_array($day, config('timetable.days'), true) || $start < $opens || $end > $closes
            || ($start - $opens) % $interval !== 0) {
            return 'Class must fit the configured teaching days, hours and start interval.';
        }
        $windows = $class->tutor->tutorAvailabilities;
        // Preserve the current convention: no availability records means unrestricted availability.
        if ($windows->isEmpty()) {
            return null;
        }
        $available = $windows->contains(fn ($window) => $window->day_of_week === $day
            && $this->minutes($window->start_time) <= $start
            && $this->minutes($window->end_time) >= $end);
        return $available ? null : 'tutor is unavailable for the full class.';
    }

    private function minutes(string $time): float
    {
        $parts = explode(':', $time);
        return (int) $parts[0] * 60 + (int) $parts[1] + (int) ($parts[2] ?? 0) / 60;
    }
}
