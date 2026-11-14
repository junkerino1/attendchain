<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Assembles and executes the 3-stage validation chain for student leave applications:
 *              DateRangeAndEnrollmentHandler -> DuplicateLeaveOverlapHandler -> QuotaBalanceCheckHandler.
 */

namespace App\Patterns\Chain\Pipelines;

use App\Patterns\Chain\Contexts\LeaveValidationContext;
use App\Patterns\Chain\Handlers\Leave\DateRangeAndEnrollmentHandler;
use App\Patterns\Chain\Handlers\Leave\DuplicateLeaveOverlapHandler;
use App\Patterns\Chain\Handlers\Leave\QuotaBalanceCheckHandler;

class LeaveApplicationValidationPipeline
{
    public function validate(LeaveValidationContext $context): LeaveValidationContext
    {
        $dateAndEnrollment = new DateRangeAndEnrollmentHandler();
        $overlapCheck = new DuplicateLeaveOverlapHandler();
        $quotaCheck = new QuotaBalanceCheckHandler();

        $dateAndEnrollment
            ->setNext($overlapCheck)
            ->setNext($quotaCheck);

        $dateAndEnrollment->handle($context);

        return $context;
    }
}
