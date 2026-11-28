<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Standardized JSON API resource for LeaveQuota records and policy defaults.
 */

namespace App\Http\Resources;

use App\Models\LeaveQuota;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LeaveQuota
 */
class LeaveQuotaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $effectiveLimit = $this->effectiveTotalLimit();
        $used = (int) $this->used_days;
        $pending = (int) $this->pending_days;
        $remaining = $this->remainingDays();
        $utilizationPct = $effectiveLimit > 0
            ? round((($used + $pending) / $effectiveLimit) * 100, 2)
            : 0.0;
        $categoryPools = $this->categoryPoolSummary();

        return [
            'id' => $this->id,
            'scope' => $this->student_id === null ? 'term_policy' : 'student_ledger',
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn () => $this->student !== null ? [
                'id' => $this->student->id,
                'student_number' => $this->student->student_number,
                'name' => $this->student->name,
            ] : null),
            'academic_term_id' => $this->academic_term_id,
            'academic_term_code' => $this->whenLoaded('academicTerm', fn () => $this->academicTerm?->code ?? 'GLOBAL'),
            'annual_limit' => (int) $this->annual_limit,
            'medical_limit' => (int) $this->medical_limit,
            'emergency_limit' => (int) $this->emergency_limit,
            'carry_forward_days' => (int) $this->carry_forward_days,
            'effective_total_limit' => $effectiveLimit,
            'used_days' => $used,
            'pending_days' => $pending,
            'remaining_days' => $remaining,
            'medical_used_days' => $categoryPools['medical_used_days'],
            'medical_pending_days' => $categoryPools['medical_pending_days'],
            'medical_remaining_days' => $categoryPools['medical_remaining_days'],
            'emergency_used_days' => $categoryPools['emergency_used_days'],
            'emergency_pending_days' => $categoryPools['emergency_pending_days'],
            'emergency_remaining_days' => $categoryPools['emergency_remaining_days'],
            'utilization_percentage' => $utilizationPct,
            'is_active' => (bool) $this->is_active,
            'remarks' => $this->remarks,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
