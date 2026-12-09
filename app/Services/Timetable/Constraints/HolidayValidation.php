<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Models\AcademicHoliday;
use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\DatedTimetableContext;
use App\Services\Timetable\TimetableContext;

class HolidayValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        if (! $context instanceof DatedTimetableContext) return 'Holiday validation requires a dated context.';
        $holiday = $context->holidays !== null
            ? $context->holidays->contains(fn ($day) => $day->academic_term_id === $context->termId
                && $day->date->toDateString() === $context->start->toDateString())
            : AcademicHoliday::where('academic_term_id', $context->termId)
                ->whereDate('date', $context->start->toDateString())->exists();
        return $holiday ? 'This date is a holiday.' : null;
    }
}
