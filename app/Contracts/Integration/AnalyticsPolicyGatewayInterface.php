<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics Integration
 * Description: Contract for retrieving effective low-attendance alert policy thresholds from Module 4
 *              (Module 4 REST API when HTTP mode is enabled, or Eloquent ORM fallback).
 */

namespace App\Contracts\Integration;

interface AnalyticsPolicyGatewayInterface
{
    /**
     * @return array{policy_id: int|null, academic_term_id: int|null, min_attendance_percentage: float, late_warning_threshold: int, alert_cooldown_days: int}
     */
    public function getEffectivePolicy(?int $academicTermId = null): array;

    public function sourceName(): string;
}
