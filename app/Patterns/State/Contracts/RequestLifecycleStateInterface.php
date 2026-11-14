<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (State Pattern)
 * Description: Contract for request lifecycle states governing valid transitions
 *              (pending -> approved | rejected | cancelled) for leave and class-replacement requests.
 */

namespace App\Patterns\State\Contracts;

use App\Patterns\State\DTO\StateTransitionResult;
use App\Patterns\State\RequestStateContext;

interface RequestLifecycleStateInterface
{
    public function statusName(): string;

    public function canApprove(): bool;

    public function canReject(): bool;

    public function canCancel(): bool;

    public function approve(
        RequestStateContext $context,
        int $reviewerUserId,
        ?string $remarks = null
    ): StateTransitionResult;

    public function reject(
        RequestStateContext $context,
        int $reviewerUserId,
        string $remarks
    ): StateTransitionResult;

    public function cancel(
        RequestStateContext $context,
        ?string $reason = null
    ): StateTransitionResult;
}
