<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (State Pattern)
 * Description: Concrete terminal state for rejected requests; prevents re-approving,
 *              re-rejecting, or cancelling a closed rejected decision.
 */

namespace App\Patterns\State\States;

use App\Patterns\State\Contracts\RequestLifecycleStateInterface;
use App\Patterns\State\DTO\StateTransitionResult;
use App\Patterns\State\RequestStateContext;
use DomainException;

class RejectedRequestState implements RequestLifecycleStateInterface
{
    public function statusName(): string
    {
        return 'rejected';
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
        throw new DomainException('Cannot approve a request that has already been [rejected].');
    }

    public function reject(
        RequestStateContext $context,
        int $reviewerUserId,
        string $remarks
    ): StateTransitionResult {
        throw new DomainException('Cannot reject a request that is already in [rejected] status.');
    }

    public function cancel(
        RequestStateContext $context,
        ?string $reason = null
    ): StateTransitionResult {
        throw new DomainException('Cannot cancel a request that has already been [rejected].');
    }
}
