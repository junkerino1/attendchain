<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Handler 2 (Leave): Prevents duplicate or overlapping pending/approved leave requests
 *              for the same student across overlapping dates and course/session scope.
 */

namespace App\Patterns\Chain\Handlers\Leave;

use App\Models\LeaveRequest;
use App\Patterns\Chain\AbstractValidationHandler;
use App\Patterns\Chain\Contexts\LeaveValidationContext;

class DuplicateLeaveOverlapHandler extends AbstractValidationHandler
{
    protected function process(object $context): bool
    {
        if (! $context instanceof LeaveValidationContext) {
            return false;
        }

        $overlapQuery = LeaveRequest::query()
            ->where('student_id', $context->student->id)
            ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
            ->whereDate('start_date', '<=', $context->endDate)
            ->whereDate('end_date', '>=', $context->startDate);

        if ($context->resolvedCourseOfferingId !== null) {
            $overlapQuery->where(function ($q) use ($context): void {
                $q->whereNull('course_offering_id')
                    ->orWhere('course_offering_id', $context->resolvedCourseOfferingId);
            });
        }

        $existing = $overlapQuery->first();

        if ($existing !== null) {
            $context->addError(
                'start_date',
                sprintf(
                    'An overlapping %s leave request (%s: %s to %s) already exists for these dates.',
                    $existing->status,
                    $existing->reference_code,
                    $existing->start_date?->toDateString(),
                    $existing->end_date?->toDateString()
                )
            );

            return false;
        }

        return true;
    }
}
