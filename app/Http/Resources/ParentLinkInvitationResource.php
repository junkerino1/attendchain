<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: API Resource transforming ParentLinkInvitation models without exposing code_hash secrets.
 */

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ParentLinkInvitation */
class ParentLinkInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'student_id' => (int) $this->student_id,
            'student_number' => $this->whenLoaded('student', fn (): ?string => $this->student?->student_number),
            'student_name' => $this->whenLoaded('student', fn (): ?string => $this->student?->name),
            'created_by_user_id' => (int) $this->created_by_user_id,
            'parent_email' => $this->parent_email,
            'code_prefix' => $this->code_prefix,
            'masked_code' => $this->code_prefix.'********',
            'status' => $this->status,
            'is_expired' => $this->isExpired(),
            'is_usable' => $this->isUsable(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'accepted_by_parent_user_id' => $this->accepted_by_parent_user_id,
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
