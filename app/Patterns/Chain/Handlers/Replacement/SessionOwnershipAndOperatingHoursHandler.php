<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Handler 1 (Replacement): Validates tutor ownership of the original ClassSession,
 *              TAR UMT Monday-Saturday (08:00-20:00) operating slots, and prevents duplicate requests.
 */

namespace App\Patterns\Chain\Handlers\Replacement;

use App\Models\ClassReplacementRequest;
use App\Patterns\Chain\AbstractValidationHandler;
use App\Patterns\Chain\Contexts\ReplacementValidationContext;
use Carbon\Carbon;

class SessionOwnershipAndOperatingHoursHandler extends AbstractValidationHandler
{
    protected function process(object $context): bool
    {
        if (! $context instanceof ReplacementValidationContext) {
            return false;
        }

        $session = $context->originalSession;
        $session->loadMissing('timetableSlot.class.courseOffering');

        $teachingClass = $session->timetableSlot?->class;
        if ($teachingClass === null) {
            $context->addError('class_session_id', 'The class session is not linked to a valid teaching class.');

            return false;
        }

        if ((int) $teachingClass->teacher_id !== (int) $context->teacher->id) {
            $context->addError('class_session_id', 'You can only request a replacement for a class session assigned to you.');

            return false;
        }

        $context->resolvedCourseOfferingId = $teachingClass->course_offering_id;

        // Check for duplicate active replacement request on the same original session
        $existingActive = ClassReplacementRequest::query()
            ->where('class_session_id', $session->id)
            ->whereIn('status', [ClassReplacementRequest::STATUS_PENDING, ClassReplacementRequest::STATUS_APPROVED])
            ->first();

        if ($existingActive !== null) {
            $context->addError(
                'class_session_id',
                sprintf(
                    'Class session already has an active %s replacement request (%s).',
                    $existingActive->status,
                    $existingActive->reference_code
                )
            );

            return false;
        }

        $proposedDate = Carbon::parse($context->proposedDate);
        // TAR UMT classes run Monday (1) through Saturday (6); Sunday (0 / ISO 7) is closed
        if ($proposedDate->dayOfWeekIso === 7) {
            $context->addError('proposed_date', 'TAR UMT replacement classes can only be scheduled Monday through Saturday (Sunday is not permitted).');

            return false;
        }

        $startTime = substr($context->proposedStartTime, 0, 5);
        $endTime = substr($context->proposedEndTime, 0, 5);

        if ($endTime <= $startTime) {
            $context->addError('proposed_end_time', 'Proposed end time must be later than proposed start time.');

            return false;
        }

        // TAR UMT operating slots: 08:00 to 20:00
        if ($startTime < '08:00' || $endTime > '20:00') {
            $context->addError('proposed_start_time', 'Replacement sessions must fall within TAR UMT operating hours (08:00 to 20:00).');

            return false;
        }

        return true;
    }
}
