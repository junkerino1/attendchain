<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Contract for retrieving student leave requests, quotas, and class replacement
 *              trends from Module 3 (REST API or deterministic fallback until Module 3 is merged).
 */

namespace App\Contracts\Integration;

use App\Patterns\Strategy\DTO\AnalyticsFilter;

interface LeaveDataGatewayInterface
{
    /**
     * @return array{source: string, leave_summary: array<string, mixed>, replacement_summary: array<string, mixed>, monthly_trends: array<int, array<string, mixed>>, by_course: array<int, array<string, mixed>>}
     */
    public function getLeaveAndReplacementTrends(AnalyticsFilter $filter): array;

    /**
     * @return array{source: string, quota: array<string, mixed>, requests: array<int, array<string, mixed>>}
     */
    public function getStudentLeaveOverview(int $studentId, ?int $academicTermId = null): array;
}
