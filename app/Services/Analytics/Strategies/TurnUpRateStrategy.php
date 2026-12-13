<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Concrete Strategy calculating class and course turn-up rates (present, late, absent, excused).
 */

namespace App\Services\Analytics\Strategies;

use App\Contracts\Analytics\AnalyticsReportStrategy;
use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\DTOs\AnalyticsReportResult;
use Illuminate\Support\Collection;

class TurnUpRateStrategy implements AnalyticsReportStrategy
{
    public function __construct(
        private readonly AcademicStructureGatewayInterface $structureGateway,
        private readonly AttendanceDataGatewayInterface $attendanceGateway
    ) {
    }

    public function identifier(): string
    {
        return 'turn_up';
    }

    public function title(): string
    {
        return 'Class & Course Turn-Up Rate Analysis';
    }

    public function calculate(AnalyticsFilter $filter): AnalyticsReportResult
    {
        $enrollmentRows = $this->structureGateway->getEnrollmentRows($filter);
        $attendanceData = $this->attendanceGateway->getAttendanceSummaries($filter, $enrollmentRows);
        $records = collect($attendanceData['records'])->filter(fn ($row) =>
            (int) ($row['present_count'] ?? 0) + (int) ($row['late_count'] ?? 0) + (int) ($row['absent_count'] ?? 0) > 0);

        $grouped = $records
            ->groupBy('class_id')
            ->map(function (Collection $items): array {
                $first = $items->first();
                $present = (int) $items->sum('present_count');
                $late = (int) $items->sum('late_count');
                $absent = (int) $items->sum('absent_count');
                $excused = (int) $items->sum('excused_count');

                $totalSessions = $present + $late + $absent;
                $attended = $present + $late;
                $turnUpRate = $totalSessions > 0 ? round(($attended / $totalSessions) * 100, 2) : 0.0;
                $punctualityRate = $totalSessions > 0 ? round(($present / $totalSessions) * 100, 2) : 0.0;

                return [
                    'class_id' => $first['class_id'],
                    'class_code' => $first['class_code'],
                    'class_type' => $first['class_type'],
                    'course_offering_id' => $first['course_offering_id'],
                    'offering_code' => $first['offering_code'],
                    'course_code' => $first['course_code'],
                    'course_name' => $first['course_name'],
                    'academic_term_code' => $first['academic_term_code'],
                    'faculty_code' => $first['faculty_code'],
                    'teacher_name' => $first['teacher_name'],
                    'enrolled_students' => $items->pluck('student_id')->unique()->count(),
                    'total_student_sessions' => $totalSessions,
                    'present_count' => $present,
                    'late_count' => $late,
                    'absent_count' => $absent,
                    'excused_count' => $excused,
                    'turn_up_rate' => $turnUpRate,
                    'punctuality_rate' => $punctualityRate,
                ];
            })
            ->sortBy('turn_up_rate')
            ->values();

        $totalSessionsAll = (int) $grouped->sum('total_student_sessions');
        $totalPresentAll = (int) $grouped->sum('present_count');
        $totalLateAll = (int) $grouped->sum('late_count');
        $totalAbsentAll = (int) $grouped->sum('absent_count');
        $totalExcusedAll = (int) $grouped->sum('excused_count');
        $attendedAll = $totalPresentAll + $totalLateAll;

        $summary = [
            'overall_turn_up_rate' => $totalSessionsAll > 0 ? round(($attendedAll / $totalSessionsAll) * 100, 2) : null,
            'overall_punctuality_rate' => $totalSessionsAll > 0 ? round(($totalPresentAll / $totalSessionsAll) * 100, 2) : null,
            'total_classes' => $grouped->count(),
            'total_enrollments' => $records->pluck('student_id')->unique()->count(),
            'total_present' => $totalPresentAll,
            'total_late' => $totalLateAll,
            'total_absent' => $totalAbsentAll,
            'total_excused' => $totalExcusedAll,
        ];

        $grouped = $grouped->take($filter->limit);
        $chartData = [
            'labels' => $grouped->map(fn (array $row) => $row['course_code'].' ('.$row['class_code'].')')->all(),
            'turn_up_rates' => $grouped->pluck('turn_up_rate')->all(),
            'punctuality_rates' => $grouped->pluck('punctuality_rate')->all(),
            'breakdown' => [
                'present' => $totalPresentAll,
                'late' => $totalLateAll,
                'absent' => $totalAbsentAll,
                'excused' => $totalExcusedAll,
            ],
        ];

        return new AnalyticsReportResult(
            strategyKey: $this->identifier(),
            title: $this->title(),
            summary: $summary,
            rows: $grouped->all(),
            chartData: $chartData,
            dataSources: [
                'structure' => $this->structureGateway->sourceName(),
                'attendance' => $attendanceData['source'],
            ],
            generatedAt: now()->toIso8601String(),
        );
    }
}
