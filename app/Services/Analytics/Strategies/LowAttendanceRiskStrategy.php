<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Concrete Strategy identifying low-attendance and late-arrival at-risk students
 *              using configurable AnalyticsAlertPolicy thresholds and Eloquent cooldown tracking.
 */

namespace App\Services\Analytics\Strategies;

use App\Contracts\Analytics\AnalyticsReportStrategy;
use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\DTOs\AnalyticsReportResult;
use App\Models\AnalyticsAlertPolicy;
use App\Models\LowAttendanceAlertLog;
use Illuminate\Support\Collection;

class LowAttendanceRiskStrategy implements AnalyticsReportStrategy
{
    public function __construct(
        private readonly AcademicStructureGatewayInterface $structureGateway,
        private readonly AttendanceDataGatewayInterface $attendanceGateway
    ) {
    }

    public function identifier(): string
    {
        return 'low_attendance';
    }

    public function title(): string
    {
        return 'Low-Attendance & Late-Pattern Early Intervention';
    }

    public function calculate(AnalyticsFilter $filter): AnalyticsReportResult
    {
        $policy = AnalyticsAlertPolicy::resolveEffectivePolicy($filter->academicTermId);
        $minAttendancePct = $filter->thresholdOverride ?? $policy['min_attendance_percentage'];
        $lateThreshold = $policy['late_warning_threshold'];
        $cooldownDays = $policy['alert_cooldown_days'];

        $enrollmentRows = $this->structureGateway->getEnrollmentRows($filter);
        $attendanceData = $this->attendanceGateway->getAttendanceSummaries($filter, $enrollmentRows);
        $records = collect($attendanceData['records'])->filter(fn ($row) =>
            (int) ($row['present_count'] ?? 0) + (int) ($row['late_count'] ?? 0) + (int) ($row['absent_count'] ?? 0) > 0);
        $policiesByTerm = $filter->academicTermId !== null
            ? [$filter->academicTermId => $policy]
            : $records->pluck('academic_term_id')->unique()->mapWithKeys(
                fn ($termId) => [$termId => AnalyticsAlertPolicy::resolveEffectivePolicy((int) $termId)]
            )->all();

        $groupedRecords = $records->groupBy(fn (array $row) => $row['student_id'].':'.$row['course_offering_id']);

        $now = now();
        $maxCooldownDays = max(
            (int) $cooldownDays,
            ...array_map(static fn (array $p): int => (int) ($p['alert_cooldown_days'] ?? $cooldownDays), $policiesByTerm ?: [$policy])
        );
        $latestAlertsByKey = [];
        if ($groupedRecords->isNotEmpty()) {
            $studentIds = $records->pluck('student_id')->map(static fn ($id) => (int) $id)->unique()->values()->all();
            $offeringIds = $records->pluck('course_offering_id')->map(static fn ($id) => (int) $id)->unique()->values()->all();
            $alerts = LowAttendanceAlertLog::query()
                ->whereIn('student_id', $studentIds)
                ->whereIn('course_offering_id', $offeringIds)
                ->where('triggered_at', '>=', $now->copy()->subDays($maxCooldownDays))
                ->orderByDesc('triggered_at')
                ->get(['student_id', 'course_offering_id', 'academic_term_id', 'triggered_at']);

            foreach ($alerts as $alert) {
                $key = $alert->student_id.':'.$alert->course_offering_id.':'.$alert->academic_term_id;
                if (! isset($latestAlertsByKey[$key])) {
                    $latestAlertsByKey[$key] = $alert;
                }
            }
        }

        $evaluated = $groupedRecords
            ->map(function (Collection $items) use ($policiesByTerm, $policy, $filter, $latestAlertsByKey, $now): array {
                $first = $items->first();
                $termPolicy = $policiesByTerm[$first['academic_term_id']] ?? $policy;
                $minimum = $filter->thresholdOverride ?? $termPolicy['min_attendance_percentage'];
                $present = (int) $items->sum('present_count');
                $late = (int) $items->sum('late_count');
                $absent = (int) $items->sum('absent_count');
                $excused = (int) $items->sum('excused_count');

                $totalSessions = $present + $late + $absent;
                $attended = $present + $late;
                $percentage = $totalSessions > 0 ? round(($attended / $totalSessions) * 100, 2) : 100.0;

                $isLowAttendance = $percentage < $minimum;
                $isLateConcern = $late >= $termPolicy['late_warning_threshold'];
                $isAtRisk = $isLowAttendance || $isLateConcern;

                $riskLevel = 'compliant';
                if ($isLowAttendance && $percentage < 70.0) {
                    $riskLevel = 'critical';
                } elseif ($isLowAttendance) {
                    $riskLevel = 'at_risk';
                } elseif ($isLateConcern) {
                    $riskLevel = 'late_warning';
                }

                $alertKey = ((int) $first['student_id']).':'.((int) $first['course_offering_id']).':'.((int) $first['academic_term_id']);
                $candidateAlert = $latestAlertsByKey[$alertKey] ?? null;
                $latestAlert = ($candidateAlert !== null && $candidateAlert->triggered_at !== null
                    && $candidateAlert->triggered_at->gte($now->copy()->subDays((int) $termPolicy['alert_cooldown_days'])))
                    ? $candidateAlert
                    : null;

                return [
                    'student_id' => $first['student_id'],
                    'student_user_id' => $first['student_user_id'],
                    'student_number' => $first['student_number'],
                    'student_name' => $first['student_name'],
                    'student_email' => $first['student_email'],
                    'academic_term_id' => $first['academic_term_id'],
                    'academic_term_code' => $first['academic_term_code'],
                    'faculty_code' => $first['faculty_code'],
                    'programme_code' => $first['programme_code'],
                    'academic_group_label' => $first['academic_group_label'],
                    'course_offering_id' => $first['course_offering_id'],
                    'offering_code' => $first['offering_code'],
                    'course_code' => $first['course_code'],
                    'course_name' => $first['course_name'],
                    'teacher_name' => $items->pluck('teacher_name')->filter()->unique()->implode(', '),
                    'total_sessions' => $totalSessions,
                    'present_count' => $present,
                    'late_count' => $late,
                    'absent_count' => $absent,
                    'excused_count' => $excused,
                    'attendance_percentage' => $percentage,
                    'threshold_percentage' => $minimum,
                    'late_warning_threshold' => $termPolicy['late_warning_threshold'],
                    'is_low_attendance' => $isLowAttendance,
                    'is_late_concern' => $isLateConcern,
                    'is_at_risk' => $isAtRisk,
                    'risk_level' => $riskLevel,
                    'cooldown_active' => $latestAlert !== null,
                    'last_alerted_at' => $latestAlert?->triggered_at?->toIso8601String(),
                ];
            })
            ->sortBy('attendance_percentage')
            ->values();

        $atRiskRows = $evaluated->where('is_at_risk', true)->take($filter->limit)->values();
        $totalEvaluated = $evaluated->count();
        $criticalLowCount = $evaluated->where('is_low_attendance', true)->count();
        $lateWarningCount = $evaluated->where('is_late_concern', true)->count();
        $atRiskCount = $evaluated->where('is_at_risk', true)->count();
        $compliantCount = max(0, $totalEvaluated - $atRiskCount);

        $buckets = [
            'critical_under_70' => $evaluated->filter(fn ($r) => $r['is_low_attendance'] && $r['attendance_percentage'] < 70)->count(),
            'at_risk_70_to_threshold' => $evaluated->filter(fn ($r) => $r['is_low_attendance'] && $r['attendance_percentage'] >= 70)->count(),
            'watchlist_threshold_to_90' => $evaluated->filter(fn ($r) => ! $r['is_low_attendance'] && $r['attendance_percentage'] < 90)->count(),
            'healthy_90_plus' => $evaluated->filter(fn ($r) => ! $r['is_low_attendance'] && $r['attendance_percentage'] >= 90)->count(),
        ];

        $summary = [
            'threshold_percentage' => $minAttendancePct,
            'late_warning_threshold' => $lateThreshold,
            'cooldown_days' => $cooldownDays,
            'total_evaluated' => $totalEvaluated,
            'at_risk_count' => $atRiskCount,
            'below_threshold_count' => $criticalLowCount,
            'late_warning_count' => $lateWarningCount,
            'compliant_count' => $compliantCount,
            'compliance_rate' => $totalEvaluated > 0 ? round(($compliantCount / $totalEvaluated) * 100, 2) : null,
        ];

        $chartData = [
            'labels' => ['Critical (<70%)', 'At Risk (70%-Threshold)', 'Watchlist (Threshold-89%)', 'Healthy (>=90%)'],
            'counts' => array_values($buckets),
            'buckets' => $buckets,
        ];

        return new AnalyticsReportResult(
            strategyKey: $this->identifier(),
            title: $this->title(),
            summary: $summary,
            rows: $atRiskRows->all(),
            chartData: $chartData,
            dataSources: [
                'structure' => $this->structureGateway->sourceName(),
                'attendance' => $attendanceData['source'],
                'policy' => 'eloquent_orm',
            ],
            generatedAt: now()->toIso8601String(),
        );
    }
}
