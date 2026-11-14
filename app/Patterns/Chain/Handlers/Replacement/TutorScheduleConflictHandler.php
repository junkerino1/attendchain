<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Handler 3 (Replacement): Checks tutor timetable clashes and competing replacement
 *              sessions at the proposed date and time window.
 */

namespace App\Patterns\Chain\Handlers\Replacement;

use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Patterns\Chain\AbstractValidationHandler;
use App\Patterns\Chain\Contexts\ReplacementValidationContext;
use Carbon\Carbon;

class TutorScheduleConflictHandler extends AbstractValidationHandler
{
    protected function process(object $context): bool
    {
        if (! $context instanceof ReplacementValidationContext) {
            return false;
        }

        $teacher = $context->teacher;
        $date = $context->proposedDate;
        $startDateTime = Carbon::parse("{$date} {$context->proposedStartTime}");
        $endDateTime = Carbon::parse("{$date} {$context->proposedEndTime}");

        // 1. Check tutor's other scheduled ClassSessions on the proposed date
        $sessionClashExists = ClassSession::query()
            ->where('id', '!=', $context->originalSession->id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('session_date', $date)
            ->where('starts_at', '<', $endDateTime)
            ->where('ends_at', '>', $startDateTime)
            ->whereHas('timetableSlot.class', function ($q) use ($teacher): void {
                $q->where('teacher_id', $teacher->id);
            })
            ->exists();

        // 2. Check tutor's other pending/approved ClassReplacementRequests on the proposed date
        $replacementClashExists = ClassReplacementRequest::query()
            ->where('teacher_id', $teacher->id)
            ->whereDate('proposed_date', $date)
            ->whereIn('status', [ClassReplacementRequest::STATUS_PENDING, ClassReplacementRequest::STATUS_APPROVED])
            ->where('proposed_start_time', '<', $endDateTime->format('H:i:s'))
            ->where('proposed_end_time', '>', $startDateTime->format('H:i:s'))
            ->exists();

        if ($sessionClashExists || $replacementClashExists) {
            $context->hasTutorConflict = true;
            $context->setConflictDetail('tutor_conflict', [
                'teacher_name' => $teacher->name,
                'scheduled_session_clash' => $sessionClashExists,
                'competing_replacement_clash' => $replacementClashExists,
            ]);

            if ($context->strictConflictRejection) {
                $context->addError(
                    'proposed_start_time',
                    "Tutor {$teacher->name} already has an overlapping class or replacement request on {$date} between {$context->proposedStartTime} and {$context->proposedEndTime}."
                );

                return false;
            }
        }

        return true;
    }
}
