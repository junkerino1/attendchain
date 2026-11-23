<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Standardized JSON API resource for ClassReplacementRequest including State Pattern
 *              transitions, original/replacement session details, conflict flags, and review remarks.
 */

namespace App\Http\Resources;

use App\Models\ClassReplacementRequest;
use App\Patterns\State\RequestStateContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ClassReplacementRequest
 */
class ClassReplacementRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $stateContext = RequestStateContext::fromStatus($this->status);

        $tutorModel = $this->relationLoaded('tutor')
            ? $this->tutor
            : ($this->relationLoaded('teacher') ? $this->teacher : null);

        $tutorPayload = $tutorModel !== null ? [
            'id' => $tutorModel->id,
            'staff_number' => $tutorModel->staff_number,
            'name' => $tutorModel->name,
        ] : null;

        return [
            'id' => $this->id,
            'reference_code' => $this->reference_code,
            'class_session_id' => $this->class_session_id,
            'original_session' => $this->whenLoaded('classSession', fn () => [
                'id' => $this->classSession?->id,
                'session_date' => $this->classSession?->session_date?->toDateString(),
                'starts_at' => $this->classSession?->starts_at?->toIso8601String(),
                'ends_at' => $this->classSession?->ends_at?->toIso8601String(),
                'status' => $this->classSession?->status,
            ]),
            'replacement_session_id' => $this->replacement_session_id,
            'replacement_session' => $this->whenLoaded('replacementSession', fn () => $this->replacementSession !== null ? [
                'id' => $this->replacementSession->id,
                'session_date' => $this->replacementSession->session_date?->toDateString(),
                'starts_at' => $this->replacementSession->starts_at?->toIso8601String(),
                'ends_at' => $this->replacementSession->ends_at?->toIso8601String(),
                'venue_id' => $this->replacementSession->venue_id,
                'replacement_for_session_id' => $this->replacementSession->replacement_for_session_id,
                'status' => $this->replacementSession->status,
            ] : null),
            'tutor_id' => $this->tutor_id,
            'teacher_id' => $this->tutor_id,
            'tutor' => $this->when($this->relationLoaded('tutor') || $this->relationLoaded('teacher'), fn () => $tutorPayload),
            'teacher' => $this->when($this->relationLoaded('tutor') || $this->relationLoaded('teacher'), fn () => $tutorPayload),
            'course_offering_id' => $this->course_offering_id,
            'course' => $this->whenLoaded('courseOffering', fn () => [
                'course_offering_id' => $this->courseOffering?->id,
                'offering_code' => $this->courseOffering?->offering_code,
                'code' => $this->courseOffering?->course?->code,
                'name' => $this->courseOffering?->course?->name,
            ]),
            'proposed_venue_id' => $this->proposed_venue_id,
            'proposed_venue' => $this->whenLoaded('proposedVenue', fn () => $this->proposedVenue !== null ? [
                'id' => $this->proposedVenue->id,
                'code' => $this->proposedVenue->code,
                'venue_type' => $this->proposedVenue->venue_type,
                'capacity' => $this->proposedVenue->capacity,
            ] : null),
            'proposed_date' => $this->proposed_date?->toDateString(),
            'proposed_start_time' => $this->proposed_start_time,
            'proposed_end_time' => $this->proposed_end_time,
            'reason' => $this->reason,
            'status' => $this->status,
            'available_transitions' => $stateContext->availableTransitions(),
            'has_venue_conflict' => (bool) $this->has_venue_conflict,
            'has_tutor_conflict' => (bool) $this->has_tutor_conflict,
            'reviewed_by_user_id' => $this->reviewed_by_user_id,
            'reviewer_name' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'review_remarks' => $this->review_remarks,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'metadata' => $this->metadata ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
