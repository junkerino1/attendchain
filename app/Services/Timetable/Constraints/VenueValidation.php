<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\TimetableContext;
use App\Models\TeachingClass;
use App\Models\Venue;

/** Check venue type, access and capacity for distinct participating students. */
class VenueValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        return $this->validateVenue($context->class, $context->venue);
    }

    /** Venue selection can call this rule without assembling a placement chain. */
    public function validateVenue(TeachingClass $class, Venue $venue): ?string
    {
        if ($venue->venue_type !== $class->required_venue_type) {
            return 'Venue type does not match the class.';
        }
        $students = $class->academicGroups->flatMap(fn ($group) => $group->students->modelKeys())->unique()->count();
        if ($venue->capacity < $students) {
            return "Venue has insufficient capacity for {$students} students.";
        }
        return $venue->access_type === 'all' ? null : 'Venue access is restricted.';
    }
}
