<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Patterns\Chain\Pipelines;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\Constraints\ClassValidation;
use App\Services\Timetable\Constraints\DailyHoursValidation;
use App\Services\Timetable\Constraints\GroupScheduleValidation;
use App\Services\Timetable\Constraints\HolidayValidation;
use App\Services\Timetable\Constraints\LectureLimitValidation;
use App\Services\Timetable\Constraints\MandatoryBreakValidation;
use App\Services\Timetable\Constraints\ReplacementDateValidation;
use App\Services\Timetable\Constraints\TutorValidation;
use App\Services\Timetable\Constraints\VenueClosureValidation;
use App\Services\Timetable\Constraints\VenueValidation;
use App\Services\Timetable\DatedTimetableContext;

/** JK's replacement chain reuses the normal components while preserving actual-date restrictions. */
class ReplacementTimetablePipeline
{
    private readonly AbstractTimetableConstraint $first;

    public function __construct()
    {
        $this->first = new ReplacementDateValidation();
        $this->first->setNext(new ClassValidation())
            ->setNext(new VenueValidation())->setNext(new TutorValidation())
            ->setNext(new HolidayValidation())->setNext(new VenueClosureValidation())
            ->setNext(new GroupScheduleValidation())->setNext(new LectureLimitValidation())
            ->setNext(new MandatoryBreakValidation())->setNext(new DailyHoursValidation());
    }

    public function validate(DatedTimetableContext $context): ?string
    {
        return $this->first->handle($context);
    }
}
