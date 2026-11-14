<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Handler 1 (Leave): Validates date range ordering, computes inclusive total days,
 *              resolves academic term/course offering from ClassSession, and verifies student enrollment.
 */

namespace App\Patterns\Chain\Handlers\Leave;

use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Patterns\Chain\AbstractValidationHandler;
use App\Patterns\Chain\Contexts\LeaveValidationContext;
use Carbon\Carbon;

class DateRangeAndEnrollmentHandler extends AbstractValidationHandler
{
    protected function process(object $context): bool
    {
        if (! $context instanceof LeaveValidationContext) {
            return false;
        }

        $start = Carbon::parse($context->startDate)->startOfDay();
        $end = Carbon::parse($context->endDate)->startOfDay();

        if ($end->lt($start)) {
            $context->addError('end_date', 'The end date must be on or after the start date.');

            return false;
        }

        $days = (int) $start->diffInDays($end) + 1;
        if ($days < 1 || $days > 30) {
            $context->addError('end_date', 'A single leave application must span between 1 and 30 days.');

            return false;
        }

        $context->calculatedDays = $days;

        // If a specific ClassSession is provided, resolve its course offering and term
        if ($context->classSessionId !== null) {
            $session = ClassSession::query()
                ->with('timetableSlot.class.courseOffering')
                ->find($context->classSessionId);

            if ($session === null) {
                $context->addError('class_session_id', 'The selected class session does not exist.');

                return false;
            }

            if ($session->status === 'cancelled') {
                $context->addError('class_session_id', 'Cannot apply for leave on a cancelled class session.');

                return false;
            }

            $offering = $session->timetableSlot?->class?->courseOffering;
            if ($offering !== null) {
                if ($context->resolvedCourseOfferingId !== null && $context->resolvedCourseOfferingId !== $offering->id) {
                    $context->addError('class_session_id', 'The selected class session does not belong to the specified course offering.');

                    return false;
                }
                $context->resolvedCourseOfferingId = $offering->id;
                $context->resolvedAcademicTermId ??= $offering->academic_term_id;
            }
        }

        // Verify course offering enrollment if specified
        if ($context->resolvedCourseOfferingId !== null) {
            $offering = CourseOffering::query()->find($context->resolvedCourseOfferingId);
            if ($offering === null) {
                $context->addError('course_offering_id', 'The selected course offering does not exist.');

                return false;
            }

            $context->resolvedAcademicTermId ??= $offering->academic_term_id;

            $isEnrolled = $context->student->academicGroups()
                ->whereHas('classes', function ($q) use ($offering): void {
                    $q->where('course_offering_id', $offering->id);
                })
                ->exists();

            if (! $isEnrolled) {
                $context->addError('course_offering_id', 'Student is not enrolled in the specified course offering.');

                return false;
            }
        }

        // Resolve active academic term if still null
        if ($context->resolvedAcademicTermId === null) {
            $matchedTerm = AcademicTerm::query()
                ->whereDate('start_date', '<=', $start->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->first()
                ?? AcademicTerm::query()->orderByDesc('start_date')->first();

            $context->resolvedAcademicTermId = $matchedTerm?->id;
        }

        $context->setMeta('validated_days', $days);

        return true;
    }
}
