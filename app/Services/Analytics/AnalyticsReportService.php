<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Shared application service coordinating AnalyticsContext Strategy execution,
 *              alert policy resolution, CSV export generation, and low-attendance alert triggering.
 */

namespace App\Services\Analytics;

use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Models\AnalyticsAlertPolicy;
use App\Models\CourseOffering;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\DTOs\AnalyticsFilter;
use App\Services\Notifications\NotificationDispatchService;

class AnalyticsReportService
{
    public function __construct(
        private readonly AnalyticsContext $analyticsContext,
        private readonly AcademicStructureGatewayInterface $structureGateway,
        private readonly NotificationDispatchService $dispatchService
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOverview(AnalyticsFilter $filter, string $strategyKey = 'all'): array
    {
        $policy = AnalyticsAlertPolicy::resolveEffectivePolicy($filter->academicTermId);
        $reports = [];

        if ($strategyKey === 'all') {
            foreach ($this->analyticsContext->executeAll($filter) as $key => $result) {
                $reports[$key] = $result->toArray();
            }
        } else {
            $result = $this->analyticsContext->useStrategy($strategyKey)->execute($filter);
            $reports[$strategyKey] = $result->toArray();
        }

        $notificationStats = [
            'total' => NotificationRecord::query()->count(),
            'sent' => NotificationRecord::query()->withStatus(NotificationRecord::STATUS_SENT)->count(),
            'failed' => NotificationRecord::query()->withStatus(NotificationRecord::STATUS_FAILED)->count(),
            'low_attendance_sent' => NotificationRecord::query()
                ->ofEventType(NotificationRecord::EVENT_LOW_ATTENDANCE)
                ->withStatus(NotificationRecord::STATUS_SENT)
                ->count(),
        ];

        if (request()->user()?->getRawOriginal('role') === 'tutor') {
            $notificationStats = null;
        }

        return [
            'filter' => $filter->toArray(),
            'active_policy' => $policy,
            'reports' => $reports,
            'notification_stats' => $notificationStats,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function runStrategy(string $strategyKey, AnalyticsFilter $filter): array
    {
        return $this->analyticsContext
            ->useStrategy($strategyKey)
            ->execute($filter)
            ->toArray();
    }

    public function getFilterOptions(): array
    {
        return $this->structureGateway->getFilterOptions();
    }

    /**
     * Evaluates low-attendance risks and triggers Observer-based alerts for matching students/courses.
     *
     * @return array{evaluated_at_risk: int, notifications_created: int, skipped_cooldown: int, details: array<int, array<string, mixed>>}
     */
    public function triggerLowAttendanceAlerts(
        ?int $studentId = null,
        ?int $courseOfferingId = null,
        ?int $academicTermId = null,
        bool $force = false,
        bool $scheduledCheck = false
    ): array {
        $filter = new AnalyticsFilter(
            academicTermId: $academicTermId,
            courseOfferingId: $courseOfferingId,
            limit: PHP_INT_MAX,
            scheduledCheck: $scheduledCheck,
            studentId: $studentId
        );

        $riskReport = $this->analyticsContext->useStrategy('low_attendance')->execute($filter);
        abort_unless(($riskReport->dataSources['attendance'] ?? '') === 'module2_api', 409, 'Verified attendance data is required to send alerts.');
        $rows = collect($riskReport->rows);

        if ($studentId !== null) {
            $rows = $rows->where('student_id', $studentId);
        }
        if ($courseOfferingId !== null) {
            $rows = $rows->where('course_offering_id', $courseOfferingId);
        }

        $createdCount = 0;
        $skippedCooldown = 0;
        $details = [];

        foreach ($rows as $row) {
            $student = Student::query()->find((int) $row['student_id']);
            $offering = CourseOffering::query()->find((int) $row['course_offering_id']);

            if ($student === null || $offering === null) {
                continue;
            }

            $outcome = $this->dispatchService->dispatchLowAttendanceAlert(
                student: $student,
                courseOffering: $offering,
                attendancePercentage: (float) $row['attendance_percentage'],
                lateCount: (int) $row['late_count'],
                absentCount: (int) $row['absent_count'],
                force: $force,
            );

            if ($outcome['skipped_cooldown']) {
                $skippedCooldown++;
            }

            $dispatchedIds = array_map(
                fn (NotificationRecord $n) => $n->id,
                $outcome['dispatched']
            );
            $createdCount += count($dispatchedIds);

            $details[] = [
                'student_id' => $student->id,
                'student_number' => $student->student_number,
                'course_offering_id' => $offering->id,
                'course_code' => $row['course_code'],
                'attendance_percentage' => $row['attendance_percentage'],
                'skipped_cooldown' => $outcome['skipped_cooldown'],
                'notification_ids' => $dispatchedIds,
            ];
        }

        return [
            'evaluated_at_risk' => $rows->count(),
            'notifications_created' => $createdCount,
            'skipped_cooldown' => $skippedCooldown,
            'details' => $details,
        ];
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, scalar>>}
     */
    public function prepareCsvExport(AnalyticsFilter $filter, string $strategyKey = 'low_attendance'): array
    {
        $validStrategy = in_array($strategyKey, ['turn_up', 'low_attendance', 'leave_trends'], true)
            ? $strategyKey
            : 'low_attendance';

        $report = $this->analyticsContext->useStrategy($validStrategy)->execute($filter);

        if ($report->rows === []) {
            return [
                'headers' => ['Message'],
                'rows' => [['No records matched the selected filters.']],
            ];
        }

        $headers = array_keys($report->rows[0]);
        $csvRows = [];

        foreach ($report->rows as $row) {
            $csvRows[] = array_map(
                static fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : (is_scalar($value) ? $value : json_encode($value)),
                array_values($row)
            );
        }

        return [
            'headers' => $headers,
            'rows' => $csvRows,
        ];
    }
}
