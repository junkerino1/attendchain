<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Assembles and executes the 3-stage validation chain for tutor class-replacement requests:
 *              SessionOwnershipAndOperatingHoursHandler -> VenueAvailabilityConflictHandler -> TutorScheduleConflictHandler.
 */

namespace App\Patterns\Chain\Pipelines;

use App\Patterns\Chain\Contexts\ReplacementValidationContext;
use App\Patterns\Chain\Handlers\Replacement\SessionOwnershipAndOperatingHoursHandler;
use App\Patterns\Chain\Handlers\Replacement\TutorScheduleConflictHandler;
use App\Patterns\Chain\Handlers\Replacement\VenueAvailabilityConflictHandler;

class ReplacementRequestValidationPipeline
{
    public function validate(ReplacementValidationContext $context): ReplacementValidationContext
    {
        $ownershipAndHours = new SessionOwnershipAndOperatingHoursHandler();
        $venueConflict = new VenueAvailabilityConflictHandler();
        $tutorConflict = new TutorScheduleConflictHandler();

        $ownershipAndHours
            ->setNext($venueConflict)
            ->setNext($tutorConflict);

        $ownershipAndHours->handle($context);

        return $context;
    }
}
