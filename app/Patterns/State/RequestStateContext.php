<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (State Pattern)
 * Description: State Pattern Context resolving concrete lifecycle states and delegating
 *              approve, reject, and cancel operations with strict transition invariant checks.
 */

namespace App\Patterns\State;

use App\Patterns\State\Contracts\RequestLifecycleStateInterface;
use App\Patterns\State\DTO\StateTransitionResult;
use App\Patterns\State\States\ApprovedRequestState;
use App\Patterns\State\States\CancelledRequestState;
use App\Patterns\State\States\PendingRequestState;
use App\Patterns\State\States\RejectedRequestState;
use InvalidArgumentException;

class RequestStateContext
{
    private RequestLifecycleStateInterface $currentState;

    public function __construct(string $initialStatus = 'pending')
    {
        $this->transitionTo(self::resolveState($initialStatus));
    }

    public static function fromStatus(string $status): self
    {
        return new self($status);
    }

    public static function resolveState(string $status): RequestLifecycleStateInterface
    {
        return match ($status) {
            'pending' => new PendingRequestState(),
            'approved' => new ApprovedRequestState(),
            'rejected' => new RejectedRequestState(),
            'cancelled' => new CancelledRequestState(),
            default => throw new InvalidArgumentException("Unsupported request lifecycle status [{$status}]."),
        };
    }

    public function transitionTo(RequestLifecycleStateInterface $nextState): void
    {
        $this->currentState = $nextState;
    }

    public function getState(): RequestLifecycleStateInterface
    {
        return $this->currentState;
    }

    public function status(): string
    {
        return $this->currentState->statusName();
    }

    /**
     * @return array{can_approve: bool, can_reject: bool, can_cancel: bool}
     */
    public function availableTransitions(): array
    {
        return [
            'can_approve' => $this->currentState->canApprove(),
            'can_reject' => $this->currentState->canReject(),
            'can_cancel' => $this->currentState->canCancel(),
        ];
    }

    public function approve(int $reviewerUserId, ?string $remarks = null): StateTransitionResult
    {
        return $this->currentState->approve($this, $reviewerUserId, $remarks);
    }

    public function reject(int $reviewerUserId, string $remarks): StateTransitionResult
    {
        return $this->currentState->reject($this, $reviewerUserId, $remarks);
    }

    public function cancel(?string $reason = null): StateTransitionResult
    {
        return $this->currentState->cancel($this, $reason);
    }
}
