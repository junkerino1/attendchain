<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (State Pattern)
 * Description: Concrete terminal state for cancelled requests; prevents approving,
 *              rejecting, or re-cancelling a withdrawn request.
 */

namespace App\Patterns\State\States;

use App\Patterns\State\Contracts\RequestLifecycleStateInterface;
use App\Patterns\State\DTO\StateTransitionResult;
use App\Patterns\State\RequestStateContext;
use DomainException;

class CancelledRequestState implements RequestLifecycleStateInterface
{
    public function statusName(): string
    {
        return 'cancelled';
    }

    public function canApprove(): bool
    {
        return false;
    }

    public function canReject(): bool
    {
        return false;
    }

    public function canCancel(): bool
    {
        return false;
    }

    public function approve(
        RequestStateContext $context,
        int $reviewerUserId,
        ?string $remarks = null
    ): StateTransitionResult {
        throw new DomainException('Cannot approve a request that has been [cancelled].');
    }

    public function reject(
        RequestStateContext $context,
        int $reviewerUserId,
        string $remarks
    ): StateTransitionResult {
        throw new DomainException('Cannot reject a request that has been [cancelled].');
    }

    public function cancel(
        RequestStateContext $context,
        ?string $reason = null
    ): StateTransitionResult {
        throw new DomainException('Request is already in [cancelled] status.');
    }
}
