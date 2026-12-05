<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: API Resource transforming AuditVerification Eloquent models into structured JSON.
 */

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AuditVerification */
class AuditVerificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'log_id' => $this->log_id,
            'verified_by_user_id' => $this->verified_by_user_id,
            'verified_by' => $this->whenLoaded('verifiedBy', fn () => $this->verifiedBy ? [
                'id' => $this->verifiedBy->id,
                'name' => $this->verifiedBy->name,
                'email' => $this->verifiedBy->email,
            ] : null),
            'request_id' => $this->request_id,
            'computed_hash' => $this->computed_hash,
            'blockchain_hash' => $this->blockchain_hash,
            'previous_hash_valid' => (bool) $this->previous_hash_valid,
            'blockchain_match' => (bool) $this->blockchain_match,
            'is_valid' => (bool) $this->is_valid,
            'discrepancy_reason' => $this->discrepancy_reason,
            'provider' => $this->provider,
            'verified_at' => $this->verified_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
