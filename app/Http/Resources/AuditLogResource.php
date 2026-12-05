<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: API Resource transforming Log Eloquent models into structured JSON audit payloads.
 */

namespace App\Http\Resources;

use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Log */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'actor' => $this->whenLoaded('user', function (): ?array {
                if ($this->user === null) {
                    return null;
                }

                $role = $this->user->role instanceof BackedEnum ? $this->user->role->value : $this->user->role;
                $status = $this->user->status instanceof BackedEnum ? $this->user->status->value : $this->user->status;

                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                    'role' => $role,
                    'status' => $status,
                ];
            }),
            'request_id' => $this->request_id,
            'module' => $this->module,
            'event_type' => $this->event_type,
            'actor_role' => $this->actor_role,
            'action' => $this->action,
            'action_payload' => $this->action_payload ?? [],
            'summarize_message' => $this->summarize_message,
            'ip' => $this->ip,
            'ua' => $this->ua,
            'timestamp' => $this->timestamp?->utc()->format('Y-m-d\TH:i:s\Z'),
            'payload_hash' => $this->payload_hash,
            'previous_hash' => $this->previous_hash,
            'blockchain_tx_hash' => $this->blockchain_tx_hash,
            'blockchain_block_index' => $this->blockchain_block_index,
            'blockchain_provider' => $this->blockchain_provider,
            'verification_status' => $this->verification_status,
            'verified_at' => $this->verified_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'ai_provider' => $this->ai_provider,
            'ai_summary_status' => $this->ai_summary_status,
            'latest_verification' => $this->whenLoaded(
                'latestVerification',
                fn () => $this->latestVerification ? (new AuditVerificationResource($this->latestVerification))->resolve($request) : null
            ),
            'verifications' => $this->whenLoaded(
                'verifications',
                fn () => AuditVerificationResource::collection($this->verifications)->resolve($request)
            ),
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
