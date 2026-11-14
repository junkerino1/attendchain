<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (State Pattern)
 * Description: Concrete terminal state for approved requests; blocks duplicate approval,
 *              retroactive rejection, or unapproved cancellation to preserve audit integrity.
 */

namespace App\Patterns\State\States;

use App\Patterns\State\Contracts\RequestLifecycleStateInterface;
use App\Patterns\State\DTO\StateTransitionResult;
use App\Patterns\State\RequestStateContext;
use DomainException;

class ApprovedRequestState implements RequestLifecycleStateInterface
{
    public function statusName(): string
    {
        return 'approved';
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
        throw new DomainException('Cannot approve a request that is already in [approved] status.');
    }

    public function reject(
        RequestStateContext $context,
        int $reviewerUserId,
        string $remarks
    ): StateTransitionResult {
        throw new DomainException('Cannot reject a request that has already been [approved].');
    }

    public function cancel(
        RequestStateContext $context,
        ?string $reason = null
    ): StateTransitionResult {
        throw new DomainException('Cannot cancel a request after it has already been [approved].');
    }
}
