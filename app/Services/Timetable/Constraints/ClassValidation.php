<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable\Constraints;

use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\TimetableContext;
use App\Models\TeachingClass;

/** Validate class term, group membership, section shape and positive duration. */
class ClassValidation extends AbstractTimetableConstraint
{
    public function validate(TimetableContext $context): ?string
    {
        return $this->validateClass($context->class, $context->termId);
    }

    /** Also reusable before a venue/time has been selected. */
    public function validateClass(TeachingClass $class, int $termId): ?string
    {
        $groups = $class->academicGroups;
        $offering = $class->courseOffering;
        if ($offering->academic_term_id !== $termId || $groups->isEmpty()) {
            return 'Class must have participating groups and belong to the timetable term.';
        }
        if ($class->class_type !== 'lecture' && $groups->count() !== 1) {
            return 'A tutorial or practical must have exactly one group.';
        }
        $levelIds = $offering->academicLevels->modelKeys();
        foreach ($groups as $group) {
            if ($group->academic_term_id !== $termId || ! in_array($group->academic_level_id, $levelIds, true)) {
                return 'A participating group is outside the offering term or academic levels.';
            }
        }
        if ($class->duration_minutes < 1 || $class->sessions_per_week < 1) {
            return 'Duration and weekly meeting count must be positive.';
        }
        // A single class must itself fit the maximum uninterrupted teaching block.
        return (new MandatoryBreakValidation())->validateIntervals(
            array_fill_keys($groups->modelKeys(), [[0, $class->duration_minutes]]));
    }
}
