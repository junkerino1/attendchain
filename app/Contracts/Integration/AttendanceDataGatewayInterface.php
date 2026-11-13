<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Contract for retrieving student attendance summaries from Module 2
 *              (Module 2 REST API or deterministic fallback until Module 2 is merged).
 */

namespace App\Contracts\Integration;

use App\Patterns\Strategy\DTO\AnalyticsFilter;
use Illuminate\Support\Collection;

interface AttendanceDataGatewayInterface
{
    /**
     * Returns attendance breakdown keyed or listed per (student_id, course_offering_id, class_id).
     *
     * @param  Collection<int, array<string, mixed>>  $enrollmentRows
     * @return array{source: string, records: array<int, array<string, mixed>>}
     */
    public function getAttendanceSummaries(AnalyticsFilter $filter, Collection $enrollmentRows): array;

    /**
     * Returns attendance summary per course offering for one specific student (Parent Portal).
     *
     * @return array{source: string, courses: array<int, array<string, mixed>>, recent_sessions: array<int, array<string, mixed>>}
     */
    public function getStudentAttendanceDetail(int $studentId, ?int $academicTermId = null): array;
}
