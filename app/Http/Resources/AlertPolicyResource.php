<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Web Services (API Resource)
 * Description: Transforms AnalyticsAlertPolicy Eloquent models into consistent JSON API payloads.
 */

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AnalyticsAlertPolicy */
class AlertPolicyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_term_id' => $this->academic_term_id,
            'academic_term_code' => $this->whenLoaded('academicTerm', fn () => $this->academicTerm?->code),
            'min_attendance_percentage' => $this->min_attendance_percentage,
            'late_warning_threshold' => $this->late_warning_threshold,
            'alert_cooldown_days' => $this->alert_cooldown_days,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
