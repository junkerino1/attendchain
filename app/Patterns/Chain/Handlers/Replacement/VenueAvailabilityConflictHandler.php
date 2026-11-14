<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Handler 2 (Replacement): Checks proposed venue capacity/type compatibility,
 *              venue unavailability windows, scheduled ClassSessions, and competing replacement requests.
 */

namespace App\Patterns\Chain\Handlers\Replacement;

use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\VenueUnavailability;
use App\Patterns\Chain\AbstractValidationHandler;
use App\Patterns\Chain\Contexts\ReplacementValidationContext;
use Carbon\Carbon;

class VenueAvailabilityConflictHandler extends AbstractValidationHandler
{
    protected function process(object $context): bool
    {
        if (! $context instanceof ReplacementValidationContext) {
            return false;
        }

        if ($context->proposedVenue === null) {
            return true;
        }

        $venue = $context->proposedVenue;
        $date = $context->proposedDate;
        $startDateTime = Carbon::parse("{$date} {$context->proposedStartTime}");
        $endDateTime = Carbon::parse("{$date} {$context->proposedEndTime}");

        // 1. Check VenueUnavailability table (Module 1)
        $unavailabilityExists = VenueUnavailability::query()
            ->where('venue_id', $venue->id)
            ->where('starts_at', '<', $endDateTime)
            ->where('ends_at', '>', $startDateTime)
            ->exists();

        // 2. Check existing scheduled ClassSessions in that venue (Module 1)
        $sessionConflictExists = ClassSession::query()
            ->where('id', '!=', $context->originalSession->id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('session_date', $date)
            ->where('starts_at', '<', $endDateTime)
            ->where('ends_at', '>', $startDateTime)
            ->whereHas('timetableSlot', function ($q) use ($venue): void {
                $q->where('venue_id', $venue->id);
            })
            ->exists();

        // 3. Check other pending/approved ClassReplacementRequests in that venue (Module 3)
        $replacementConflictExists = ClassReplacementRequest::query()
            ->where('proposed_venue_id', $venue->id)
            ->whereDate('proposed_date', $date)
            ->whereIn('status', [ClassReplacementRequest::STATUS_PENDING, ClassReplacementRequest::STATUS_APPROVED])
            ->where('proposed_start_time', '<', $endDateTime->format('H:i:s'))
            ->where('proposed_end_time', '>', $startDateTime->format('H:i:s'))
            ->exists();

        if ($unavailabilityExists || $sessionConflictExists || $replacementConflictExists) {
            $context->hasVenueConflict = true;
            $context->setConflictDetail('venue_conflict', [
                'venue_code' => $venue->code,
                'unavailability_window' => $unavailabilityExists,
                'scheduled_session_overlap' => $sessionConflictExists,
                'competing_replacement_overlap' => $replacementConflictExists,
            ]);

            if ($context->strictConflictRejection) {
                $context->addError(
                    'proposed_venue_id',
                    "Venue {$venue->code} has a scheduling conflict on {$date} between {$context->proposedStartTime} and {$context->proposedEndTime}."
                );

                return false;
            }
        }

        return true;
    }
}
