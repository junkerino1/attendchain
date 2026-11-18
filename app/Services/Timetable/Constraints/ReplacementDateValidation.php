<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\DatedTimetableContext;
use App\Services\Timetable\TimetableContext;

/** A replacement must be future, after the original and inside the teaching term. */
class ReplacementDateValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        if (! $context instanceof DatedTimetableContext) return 'Replacement validation requires a dated context.';
        $term = $context->original->timetableSlot->timetable->academicTerm;
        if ($context->start->lte(now()) || $context->start->lt($context->original->starts_at)
            || $context->start->toDateString() < $term->start_date->toDateString()
            || $context->end->toDateString() > $term->end_date->toDateString()
            || $context->end->toDateString() !== $context->start->toDateString() || $context->start->second !== 0) {
            return 'Choose a future time within the same term, after the original lesson.';
        }
        return null;
    }
}
