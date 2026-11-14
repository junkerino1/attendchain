<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Eloquent ORM model for leave_quotas managing student leave allowances,
 *              term-default quota policies, used days, pending days, and remaining balance calculations.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveQuota extends Model
{
    protected $table = 'leave_quotas';

    protected $fillable = [
        'student_id',
        'academic_term_id',
        'annual_limit',
        'medical_limit',
        'emergency_limit',
        'used_days',
        'pending_days',
        'carry_forward_days',
        'is_active',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'academic_term_id' => 'integer',
            'annual_limit' => 'integer',
            'medical_limit' => 'integer',
            'emergency_limit' => 'integer',
            'used_days' => 'integer',
            'pending_days' => 'integer',
            'carry_forward_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePolicyDefaults(Builder $query): Builder
    {
        return $query->whereNull('student_id');
    }

    public function scopeForStudent(Builder $query, int $studentId): Builder
    {
        return $query->where('student_id', $studentId);
    }

    public function effectiveTotalLimit(): int
    {
        return max(0, (int) $this->annual_limit + (int) $this->carry_forward_days);
    }

    public function remainingDays(): int
    {
        return max(0, $this->effectiveTotalLimit() - (int) $this->used_days - (int) $this->pending_days);
    }

    /**
     * Resolve or initialize the effective LeaveQuota Eloquent record for a student and term,
     * inheriting limits from the active term policy or config defaults when first created.
     */
    public static function resolveOrCreateForStudent(int $studentId, ?int $academicTermId = null): self
    {
        $existing = self::query()
            ->where('student_id', $studentId)
            ->where('academic_term_id', $academicTermId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $defaults = self::resolveDefaultPolicyLimits($academicTermId);

        return self::query()->create([
            'student_id' => $studentId,
            'academic_term_id' => $academicTermId,
            'annual_limit' => $defaults['annual_limit'],
            'medical_limit' => $defaults['medical_limit'],
            'emergency_limit' => $defaults['emergency_limit'],
            'used_days' => 0,
            'pending_days' => 0,
            'carry_forward_days' => $defaults['carry_forward_days'],
            'is_active' => true,
            'remarks' => 'Auto-initialized from term policy defaults',
        ]);
    }

    /**
     * Resolve term-default quota policy (where student_id IS NULL), falling back to global policy or config.
     *
     * @return array{annual_limit: int, medical_limit: int, emergency_limit: int, carry_forward_days: int, academic_term_id: int|null}
     */
    public static function resolveDefaultPolicyLimits(?int $academicTermId = null): array
    {
        if ($academicTermId !== null) {
            $termPolicy = self::query()
                ->active()
                ->policyDefaults()
                ->where('academic_term_id', $academicTermId)
                ->first();

            if ($termPolicy !== null) {
                return [
                    'annual_limit' => (int) $termPolicy->annual_limit,
                    'medical_limit' => (int) $termPolicy->medical_limit,
                    'emergency_limit' => (int) $termPolicy->emergency_limit,
                    'carry_forward_days' => (int) $termPolicy->carry_forward_days,
                    'academic_term_id' => $termPolicy->academic_term_id,
                ];
            }
        }

        $globalPolicy = self::query()
            ->active()
            ->policyDefaults()
            ->whereNull('academic_term_id')
            ->first();

        if ($globalPolicy !== null) {
            return [
                'annual_limit' => (int) $globalPolicy->annual_limit,
                'medical_limit' => (int) $globalPolicy->medical_limit,
                'emergency_limit' => (int) $globalPolicy->emergency_limit,
                'carry_forward_days' => (int) $globalPolicy->carry_forward_days,
                'academic_term_id' => null,
            ];
        }

        return [
            'annual_limit' => (int) config('attendchain.leave.default_annual_limit', 10),
            'medical_limit' => (int) config('attendchain.leave.default_medical_limit', 14),
            'emergency_limit' => (int) config('attendchain.leave.default_emergency_limit', 5),
            'carry_forward_days' => 0,
            'academic_term_id' => $academicTermId,
        ];
    }
}
