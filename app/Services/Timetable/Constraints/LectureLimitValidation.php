<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\TimetableContext;

/** Apply the maximum of two lectures per participating group per day. */
class LectureLimitValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        return $this->validateCounts($context->lectureCounts());
    }

    /** The same count rule can be used for a weekly placement or dated-session summary. */
    public function validateCounts(array $lectureCounts): ?string
    {
        foreach ($lectureCounts as $groupId => $count) {
            if ($count > 2) {
                return "Academic group #{$groupId} would exceed two lectures that day.";
            }
        }
        return null;
    }
}
