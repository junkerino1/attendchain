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
        $closed = $context->venueClosures !== null
            ? $context->venueClosures->contains(fn ($closure) => $closure->venue_id === $context->venue->id
                && $closure->starts_at->lt($context->end) && $closure->ends_at->gt($context->start))
            : VenueUnavailability::where('venue_id', $context->venue->id)
            ->where('starts_at', '<', $context->end->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $context->start->format('Y-m-d H:i:s'))->exists();
        return $closed ? 'The venue is closed during this time.' : null;
    }
}
