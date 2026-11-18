<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\TimetableContext;

/** Reject more than six teaching hours per participating group in a day. */
class DailyHoursValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        return $this->validateMinutes($context->groupMinutes());
    }

    public function validateMinutes(array $groupMinutes): ?string
    {
        foreach ($groupMinutes as $groupId => $minutes) {
            if ($minutes > 6 * 60) {
                return "Academic group #{$groupId} would exceed six hours of classes that day.";
            }
        }
        return null;
    }
}
