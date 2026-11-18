<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\TimetableContext;
use App\Services\Timetable\DatedTimetableContext;
use App\Models\TeachingClass;

/** Check clashes against existing placements, including other groups in shared lectures. */
class GroupScheduleValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        if ($context instanceof DatedTimetableContext) {
            foreach ($context->activeBookings() as $session) {
                $other = $session->timetableSlot->class;
                $overlap = $session->starts_at->lt($context->end) && $context->start->lt($session->ends_at);
                $venueId = $session->venue_id ?? $session->timetableSlot->venue_id;
                if ($overlap && ($other->tutor_id === $context->class->tutor_id || $venueId === $context->venue->id
                    || array_intersect($context->class->academicGroups->modelKeys(), $other->academicGroups->modelKeys()) !== [])) {
                    return 'The tutor, venue or participating group already has a class.';
                }
            }
            return null;
        }
        foreach ($context->existingPlacements as [$other, $venueId, $day, $start]) {
            $issue = $this->validateOverlap($context->class, $context->venue->id,
                $context->day, $context->startMinute, $other, $venueId, $day, $start);
            if ($issue !== null) {
                return $issue;
            }
        }
        return null;
    }

    /** Adjacent bookings are valid; reject only actual tutor, venue or group overlaps. */
    public function validateOverlap(TeachingClass $class, int $venueId, int $day, int $start,
        TeachingClass $other, int $otherVenueId, int $otherDay, int $otherStart): ?string
    {
        if ($day !== $otherDay || $start >= $otherStart + $other->duration_minutes
            || $otherStart >= $start + $class->duration_minutes) {
            return null;
        }
        if ($class->tutor_id === $other->tutor_id) {
            return 'tutor is already booked.';
        }
        if ($venueId === $otherVenueId) {
            return 'Venue is already booked.';
        }
        if (array_intersect($class->academicGroups->modelKeys(), $other->academicGroups->modelKeys()) !== []) {
            return 'A participating academic group is already booked.';
        }
        return null;
    }
}
