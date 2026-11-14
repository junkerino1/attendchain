<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Handler 3 (Leave): Evaluates the student's LeaveQuota balance (overall and category caps)
 *              before allowing leave submission.
 */

namespace App\Patterns\Chain\Handlers\Leave;

use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Patterns\Chain\AbstractValidationHandler;
use App\Patterns\Chain\Contexts\LeaveValidationContext;

class QuotaBalanceCheckHandler extends AbstractValidationHandler
{
    protected function process(object $context): bool
    {
        if (! $context instanceof LeaveValidationContext) {
            return false;
        }

        $quota = LeaveQuota::resolveOrCreateForStudent(
            $context->student->id,
            $context->resolvedAcademicTermId
        );

        $context->resolvedQuota = $quota;

        // Category-specific cap check (Medical vs Compassionate/Emergency vs Annual General Quota)
        if ($context->leaveType === LeaveRequest::TYPE_MEDICAL) {
            $usedMedicalDays = (int) LeaveRequest::query()
                ->where('student_id', $context->student->id)
                ->when($context->resolvedAcademicTermId !== null, fn ($q) => $q->where('academic_term_id', $context->resolvedAcademicTermId))
                ->where('leave_type', LeaveRequest::TYPE_MEDICAL)
                ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
                ->sum('total_days');

            if (($usedMedicalDays + $context->calculatedDays) > (int) $quota->medical_limit) {
                $remainingMedical = max(0, (int) $quota->medical_limit - $usedMedicalDays);
                $context->addError(
                    'leave_type',
                    sprintf(
                        'Requested medical leave (%d day(s)) exceeds remaining medical leave quota (%d day(s) available out of %d).',
                        $context->calculatedDays,
                        $remainingMedical,
                        (int) $quota->medical_limit
                    )
                );

                return false;
            }
        }

        if ($context->leaveType === LeaveRequest::TYPE_COMPASSIONATE) {
            $usedEmergencyDays = (int) LeaveRequest::query()
                ->where('student_id', $context->student->id)
                ->when($context->resolvedAcademicTermId !== null, fn ($q) => $q->where('academic_term_id', $context->resolvedAcademicTermId))
                ->where('leave_type', LeaveRequest::TYPE_COMPASSIONATE)
                ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
                ->sum('total_days');

            if (($usedEmergencyDays + $context->calculatedDays) > (int) $quota->emergency_limit) {
                $remainingEmergency = max(0, (int) $quota->emergency_limit - $usedEmergencyDays);
                $context->addError(
                    'leave_type',
                    sprintf(
                        'Requested compassionate/emergency leave (%d day(s)) exceeds remaining emergency quota (%d day(s) available out of %d).',
                        $context->calculatedDays,
                        $remainingEmergency,
                        (int) $quota->emergency_limit
                    )
                );

                return false;
            }
        }

        // General term leave quota check
        $remainingGeneral = $quota->remainingDays();
        if ($context->calculatedDays > $remainingGeneral) {
            $context->addError(
                'quota',
                sprintf(
                    'Insufficient leave quota: requested %d day(s), but only %d day(s) remain (Limit: %d, Used: %d, Pending: %d).',
                    $context->calculatedDays,
                    $remainingGeneral,
                    $quota->effectiveTotalLimit(),
                    (int) $quota->used_days,
                    (int) $quota->pending_days
                )
            );

            return false;
        }

        $context->setMeta('quota_snapshot', [
            'effective_limit' => $quota->effectiveTotalLimit(),
            'used_before' => (int) $quota->used_days,
            'pending_before' => (int) $quota->pending_days,
            'remaining_after_submission' => $remainingGeneral - $context->calculatedDays,
        ]);

        return true;
    }
}
