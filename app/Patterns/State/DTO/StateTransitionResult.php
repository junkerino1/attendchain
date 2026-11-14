<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (State Pattern)
 * Description: Immutable DTO representing a completed state transition on a LeaveRequest or ClassReplacementRequest.
 */

namespace App\Patterns\State\DTO;

use Carbon\CarbonInterface;

readonly class StateTransitionResult
{
    public function __construct(
        public string $previousStatus,
        public string $newStatus,
        public ?int $reviewedByUserId,
        public ?string $remarks,
        public CarbonInterface $transitionedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'previous_status' => $this->previousStatus,
            'new_status' => $this->newStatus,
            'reviewed_by_user_id' => $this->reviewedByUserId,
            'remarks' => $this->remarks,
            'transitioned_at' => $this->transitionedAt->toIso8601String(),
        ];
    }
}
