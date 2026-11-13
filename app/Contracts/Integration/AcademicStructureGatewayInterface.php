<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Contract for retrieving academic structure, course offerings, enrolled students,
 *              and timetable sessions from Module 1 (Eloquent ORM or Module 1 REST API).
 */

namespace App\Contracts\Integration;

use App\Patterns\Strategy\DTO\AnalyticsFilter;
use Illuminate\Support\Collection;

interface AcademicStructureGatewayInterface
{
    public function getFilterOptions(): array;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getEnrollmentRows(AnalyticsFilter $filter): Collection;

    /**
     * @return array<string, mixed>
     */
    public function getStudentScheduleOverview(int $studentId, ?int $academicTermId = null): array;

    public function sourceName(): string;
}
