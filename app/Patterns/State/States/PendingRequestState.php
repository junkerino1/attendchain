<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (State Pattern)
 * Description: Concrete state for pending requests; permits transition to approved, rejected, or cancelled.
 */

namespace App\Patterns\State\States;

use App\Patterns\State\Contracts\RequestLifecycleStateInterface;
use App\Patterns\State\DTO\StateTransitionResult;
use App\Patterns\State\RequestStateContext;

class PendingRequestState implements RequestLifecycleStateInterface
{
    public function statusName(): string
    {
        return 'pending';
    }

    public function canApprove(): bool
    {
        return true;
    }

    public function canReject(): bool
    {
        return true;
    }

    public function canCancel(): bool
    {
        return true;
    }

    public function approve(
        RequestStateContext $context,
        int $reviewerUserId,
        ?string $remarks = null
    ): StateTransitionResult {
        $context->transitionTo(new ApprovedRequestState());

        return new StateTransitionResult(
            previousStatus: 'pending',
            newStatus: 'approved',
            reviewedByUserId: $reviewerUserId,
            remarks: $remarks,
            transitionedAt: now(),
        );
    }

    public function reject(
        RequestStateContext $context,
        int $reviewerUserId,
        string $remarks
    ): StateTransitionResult {
        $context->transitionTo(new RejectedRequestState());

        return new StateTransitionResult(
            previousStatus: 'pending',
            newStatus: 'rejected',
            reviewedByUserId: $reviewerUserId,
            remarks: $remarks,
            transitionedAt: now(),
        );
    }

    public function cancel(
        RequestStateContext $context,
        ?string $reason = null
    ): StateTransitionResult {
        $context->transitionTo(new CancelledRequestState());

        return new StateTransitionResult(
            previousStatus: 'pending',
            newStatus: 'cancelled',
            reviewedByUserId: null,
            remarks: $reason,
            transitionedAt: now(),
        );
    }
}
