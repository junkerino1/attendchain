<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Patterns\Chain\Pipelines;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\Constraints\ClassValidation;
use App\Services\Timetable\Constraints\DailyHoursValidation;
use App\Services\Timetable\Constraints\GroupScheduleValidation;
use App\Services\Timetable\Constraints\LectureLimitValidation;
use App\Services\Timetable\Constraints\MandatoryBreakValidation;
use App\Services\Timetable\Constraints\TutorValidation;
use App\Services\Timetable\Constraints\VenueValidation;
use App\Services\Timetable\TimetableContext;

/** Assemble the timetable's ordered validation components; persistence stays with the generator. */
class GenerateTimetablePipeline
{
    private readonly AbstractTimetableConstraint $first;

    public function __construct()
    {
        // Use fresh instances for each composition: setNext stores a link on the component.
        $this->first = new ClassValidation();
        $this->first
            ->setNext(new TutorValidation())
            ->setNext(new VenueValidation())
            ->setNext(new GroupScheduleValidation())
            ->setNext(new LectureLimitValidation())
            ->setNext(new MandatoryBreakValidation())
            ->setNext(new DailyHoursValidation());
    }

    /** Always start at the first component, not the final value returned by setNext(). */
    public function validate(TimetableContext $context): ?string
    {
        return $this->first->handle($context);
    }
}
