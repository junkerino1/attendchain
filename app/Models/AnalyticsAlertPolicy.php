<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Eloquent ORM model for configurable attendance intervention thresholds
 *              and alert cooldown policies per academic term.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsAlertPolicy extends Model
{
    protected $table = 'analytics_alert_policies';

    protected $fillable = [
        'academic_term_id',
        'min_attendance_percentage',
        'late_warning_threshold',
        'alert_cooldown_days',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'academic_term_id' => 'integer',
            'min_attendance_percentage' => 'float',
            'late_warning_threshold' => 'integer',
            'alert_cooldown_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForTerm(Builder $query, ?int $academicTermId): Builder
    {
        if ($academicTermId === null) {
            return $query->whereNull('academic_term_id');
        }

        return $query->where('academic_term_id', $academicTermId);
    }

    /**
     * Resolve effective policy values for a given term with global & config fallback via Eloquent ORM.
     *
     * @return array{policy_id: int|null, academic_term_id: int|null, min_attendance_percentage: float, late_warning_threshold: int, alert_cooldown_days: int}
     */
    public static function resolveEffectivePolicy(?int $academicTermId = null): array
    {
        $policy = null;

        if ($academicTermId !== null) {
            $policy = static::query()
                ->active()
                ->forTerm($academicTermId)
                ->first();
        }

        if ($policy === null) {
            $policy = static::query()
                ->active()
                ->whereNull('academic_term_id')
                ->first();
        }

        if ($policy !== null) {
            return [
                'policy_id' => $policy->id,
                'academic_term_id' => $policy->academic_term_id,
                'min_attendance_percentage' => (float) $policy->min_attendance_percentage,
                'late_warning_threshold' => (int) $policy->late_warning_threshold,
                'alert_cooldown_days' => (int) $policy->alert_cooldown_days,
            ];
        }

        return [
            'policy_id' => null,
            'academic_term_id' => $academicTermId,
            'min_attendance_percentage' => (float) config('attendchain.analytics.default_min_attendance_percentage', 80.00),
            'late_warning_threshold' => (int) config('attendchain.analytics.default_late_warning_threshold', 3),
            'alert_cooldown_days' => (int) config('attendchain.analytics.default_alert_cooldown_days', 7),
        ];
    }
}
