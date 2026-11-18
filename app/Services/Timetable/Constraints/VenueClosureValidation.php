<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Models\VenueUnavailability;
use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\DatedTimetableContext;
use App\Services\Timetable\TimetableContext;

class VenueClosureValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        if (! $context instanceof DatedTimetableContext) return 'Venue closure validation requires a dated context.';
        return VenueUnavailability::where('venue_id', $context->venue->id)
            ->where('starts_at', '<', $context->end->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $context->start->format('Y-m-d H:i:s'))->exists()
            ? 'The venue is closed during this time.' : null;
    }
}
