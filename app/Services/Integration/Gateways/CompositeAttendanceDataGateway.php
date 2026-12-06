<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Composite gateway for attendance analytics data. Consumes Module 2 REST API via
 *              AttendChainApiProxy when enabled, or supplies deterministic fixture metrics mapped to
 *              real Module 1 Eloquent enrollment records until Module 2 is implemented.
 */

namespace App\Services\Integration\Gateways;

use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\Models\Student;
use App\Services\Integration\AttendChainApiProxy;
use Illuminate\Support\Collection;

class CompositeAttendanceDataGateway implements AttendanceDataGatewayInterface
{
    public function __construct(
        private readonly AttendChainApiProxy $apiProxy,
        private readonly AcademicStructureGatewayInterface $structureGateway
    ) {
    }

    public function getAttendanceSummaries(AnalyticsFilter $filter, Collection $enrollmentRows): array
    {
        if ($this->apiProxy->isModuleHttpEnabled('attendance')) {
            $remote = $this->apiProxy->get('attendance', 'summary', $filter->toArray());

            if (is_array($remote) && isset($remote['records']) && is_array($remote['records'])) {
                return [
                    'source' => 'module2_api',
                    'records' => request()->user()?->getRawOriginal('role') === 'tutor'
                        ? collect($remote['records'])->filter(function ($row) use ($enrollmentRows) {
                            return $enrollmentRows->contains(fn ($enrollment) =>
                                (int) ($row['class_id'] ?? 0) === (int) $enrollment['class_id'] &&
                                (int) ($row['student_id'] ?? 0) === (int) $enrollment['student_id']);
                        })->values()->all()
                        : $remote['records'],
                    'recent_sessions' => is_array($remote['recent_sessions'] ?? null) ? $remote['recent_sessions'] : [],
                ];
            }
        }

        if (! config('attendchain.integration.demo_fixtures', false)) {
            return ['source' => 'unavailable', 'records' => []];
        }

        // Deterministic baseline fixture mapped onto real Module 1 Eloquent enrollments
        // until Module 2 (attendance_records) is implemented.
        $records = $enrollmentRows->map(function (array $row): array {
            $totalSessions = max(1, (int) ($row['completed_sessions'] ?: $row['total_scheduled_sessions'] ?: 10));
            $breakdown = $this->deterministicBreakdown(
                (string) $row['student_number'],
                (string) $row['course_code'],
                (string) $row['class_type'],
                $totalSessions
            );

            $attended = $breakdown['present'] + $breakdown['late'] + $breakdown['excused'];
            $rate = round(($attended / $totalSessions) * 100, 2);

            return array_merge($row, [
                'total_sessions' => $totalSessions,
                'present_count' => $breakdown['present'],
                'late_count' => $breakdown['late'],
                'absent_count' => $breakdown['absent'],
                'excused_count' => $breakdown['excused'],
                'attendance_percentage' => $rate,
            ]);
        })->values()->all();

        return [
            'source' => 'stub_fixture',
            'records' => $records,
        ];
    }

    public function getStudentAttendanceDetail(int $studentId, ?int $academicTermId = null): array
    {
        $student = Student::query()->findOrFail($studentId);
        $schedule = $this->structureGateway->getStudentScheduleOverview($studentId, $academicTermId);
        $filter = new AnalyticsFilter(academicTermId: $academicTermId);

        $allEnrollments = $this->structureGateway
            ->getEnrollmentRows($filter)
            ->where('student_id', $student->id)
            ->values();

        $summaryResult = $this->getAttendanceSummaries($filter, $allEnrollments);

        $courses = collect($summaryResult['records'])
            ->filter(static function (mixed $row) use ($student): bool {
                if (! is_array($row)) {
                    return false;
                }
                if (array_key_exists('student_id', $row) && $row['student_id'] !== null) {
                    return (int) $row['student_id'] === (int) $student->id;
                }

                return true;
            })
            ->groupBy('course_offering_id')
            ->map(function (Collection $items): array {
                $first = $items->first();
                $total = (int) $items->sum('total_sessions');
                $present = (int) $items->sum('present_count');
                $late = (int) $items->sum('late_count');
                $absent = (int) $items->sum('absent_count');
                $excused = (int) $items->sum('excused_count');
                $percentage = $total > 0 ? round((($present + $late + $excused) / $total) * 100, 2) : 100.00;

                return [
                    'course_offering_id' => $first['course_offering_id'],
                    'offering_code' => $first['offering_code'] ?? '',
                    'course_code' => $first['course_code'] ?? '',
                    'course_name' => $first['course_name'] ?? '',
                    'academic_term_id' => $first['academic_term_id'] ?? null,
                    'academic_term_code' => $first['academic_term_code'] ?? '',
                    'total_sessions' => $total,
                    'present_count' => $present,
                    'late_count' => $late,
                    'absent_count' => $absent,
                    'excused_count' => $excused,
                    'attendance_percentage' => $percentage,
                ];
            })
            ->values()
            ->all();

        if ($summaryResult['source'] === 'module2_api' && ! empty($summaryResult['recent_sessions'])) {
            $recentSessions = collect($summaryResult['recent_sessions'])
                ->filter(static function (mixed $row) use ($student): bool {
                    if (! is_array($row)) {
                        return false;
                    }
                    if (array_key_exists('student_id', $row) && $row['student_id'] !== null) {
                        return (int) $row['student_id'] === (int) $student->id;
                    }

                    return true;
                })
                ->take(10)
                ->values()
                ->all();
        } elseif ($summaryResult['source'] === 'stub_fixture') {
            $recentSessions = collect($schedule['sessions'])
                ->take(10)
                ->values()
                ->map(function (array $session, int $idx) use ($student): array {
                    $statuses = ['present', 'present', 'late', 'present', 'absent'];
                    $statusIndex = (crc32($student->student_number.'|'.($session['session_id'] ?? $idx)) & 0x7fffffff) % count($statuses);

                    return array_merge($session, [
                        'attendance_status' => $session['status'] === 'completed'
                            ? $statuses[$statusIndex]
                            : 'pending',
                    ]);
                })
                ->all();
        } else {
            $recentSessions = [];
        }

        return [
            'source' => $summaryResult['source'],
            'courses' => $courses,
            'recent_sessions' => $recentSessions,
        ];
    }

    /**
     * Generates deterministic sample attendance breakdowns per student/course profile
     * so demo runs consistently exhibit healthy, late-prone, and at-risk (<80%) cohorts.
     *
     * @return array{present: int, late: int, absent: int, excused: int}
     */
    private function deterministicBreakdown(
        string $studentNumber,
        string $courseCode,
        string $classType,
        int $totalSessions
    ): array {
        $seed = abs(crc32($studentNumber.'|'.$courseCode.'|'.$classType)) % 100;

        // Specific TAR UMT demo student profiles for repeatable dashboards & alerts
        if (str_ends_with($studentNumber, '01') && str_contains($courseCode, '3173')) {
            $absent = max(1, (int) round($totalSessions * 0.25));
            $late = min(3, max(1, $totalSessions - $absent));
            $excused = 0;
            $present = max(0, $totalSessions - $absent - $late);

            return compact('present', 'late', 'absent', 'excused');
        }

        if (str_ends_with($studentNumber, '02')) {
            $absent = max(1, (int) round($totalSessions * 0.35));
            $late = min(2, max(0, $totalSessions - $absent));
            $excused = 0;
            $present = max(0, $totalSessions - $absent - $late);

            return compact('present', 'late', 'absent', 'excused');
        }

        if (str_ends_with($studentNumber, '04')) {
            $absent = max(1, (int) round($totalSessions * 0.15));
            $late = min(4, max(2, $totalSessions - $absent));
            $excused = 0;
            $present = max(0, $totalSessions - $absent - $late);

            return compact('present', 'late', 'absent', 'excused');
        }

        // General deterministic distribution
        if ($seed < 20) {
            $absent = max(1, (int) round($totalSessions * 0.25));
            $late = min(2, max(0, $totalSessions - $absent));
            $excused = 0;
        } elseif ($seed < 50) {
            $absent = (int) floor($totalSessions * 0.10);
            $late = min(2, max(0, $totalSessions - $absent));
            $excused = $totalSessions >= 8 ? 1 : 0;
        } else {
            $absent = 0;
            $late = $totalSessions >= 6 ? 1 : 0;
            $excused = 0;
        }

        $present = max(0, $totalSessions - $absent - $late - $excused);

        return compact('present', 'late', 'absent', 'excused');
    }
}
