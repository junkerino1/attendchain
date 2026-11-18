<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\TimetableContext;

/** Require a full hour's break before exceeding a four-hour teaching block. */
class MandatoryBreakValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        return $this->validateIntervals($context->groupIntervals());
    }

    /** Short gaps do not reset the teaching block and are excluded from teaching minutes. */
    public function validateIntervals(array $groupIntervals): ?string
    {
        foreach ($groupIntervals as $groupId => $intervals) {
            usort($intervals, fn ($left, $right) => $left[0] <=> $right[0]);
            $minutesSinceBreak = 0;
            $previousEnd = null;
            foreach ($intervals as [$start, $end]) {
                if ($previousEnd !== null && $start - $previousEnd >= 60) {
                    $minutesSinceBreak = 0;
                }
                $minutesSinceBreak += $end - $start;
                if ($minutesSinceBreak > 4 * 60) {
                    return "Academic group #{$groupId} needs a one-hour break after four hours of classes.";
                }
                $previousEnd = $end;
            }
        }
        return null;
    }
}
