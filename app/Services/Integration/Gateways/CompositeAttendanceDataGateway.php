<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Supplies verified Module 2 attendance or explicitly selected demo fixtures.
 */

namespace App\Services\Integration\Gateways;

use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\Models\Student;
use App\Models\TeachingClass;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Integration\AttendChainApiProxy;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

class CompositeAttendanceDataGateway implements AttendanceDataGatewayInterface
{
    private bool $batchCacheEnabled = false;

    /** @var array<string, array<string, mixed>> */
    private array $batchSummaryCache = [];

    public function __construct(
        private readonly AttendChainApiProxy $apiProxy,
        private readonly AcademicStructureGatewayInterface $structureGateway
    ) {
    }

    public function beginBatchCache(): void
    {
        $this->batchCacheEnabled = true;
        $this->batchSummaryCache = [];
    }

    public function endBatchCache(): void
    {
        $this->batchCacheEnabled = false;
        $this->batchSummaryCache = [];
    }

    public function getAttendanceSummaries(AnalyticsFilter $filter, Collection $enrollmentRows): array
    {
        $actor = request()->user();
        $cacheKey = null;
        if ($this->batchCacheEnabled) {
            $cacheKey = ($actor?->id ?? 'guest').'|'.($filter->scheduledCheck ? '1' : '0').'|'.($filter->studentId ?? 'all').'|'.json_encode($filter->toArray());
            if (array_key_exists($cacheKey, $this->batchSummaryCache)) {
                return $this->batchSummaryCache[$cacheKey];
            }
        }

        $query = $filter->toArray();
        $query['official_only'] = 1;
        if ($filter->studentId !== null) {
            $query['student_id'] = $filter->studentId;
        }

        $payload = null;
        if ($this->apiProxy->isModuleHttpEnabled('attendance')) {
            $payload = $this->remoteSummary($query);
        } elseif (config('attendchain.integration.mode') === 'auto'
            && ! config('attendchain.integration.demo_fixtures')
            && Schema::hasTable('attendance_records')
            && ($actor || $filter->scheduledCheck)) {
            $query['limit'] = PHP_INT_MAX;
            $query['include_recent'] = $filter->studentId !== null;
            $payload = app(AttendanceReportingService::class)->summary($actor, $filter->scheduledCheck, $query);
        }

        if (is_array($payload['records'] ?? null)) {
            $rows = collect($payload['records']);
            if (($payload['pagination']['truncated'] ?? false) || $rows->contains(fn ($row) => ($row['demonstration_records'] ?? 0) > 0)) {
                $result = ['source' => 'unavailable', 'records' => []];
                if ($cacheKey !== null) {
                    $this->batchSummaryCache[$cacheKey] = $result;
                }

                return $result;
            }
            if ($actor?->getRawOriginal('role') === 'admin' && $this->apiProxy->isModuleHttpEnabled('attendance') && ! request()->bearerToken()) {
                // A session-only user reaches the remote service via its internal credential.
                $facultyId = $actor->admin?->faculty_id;
                abort_unless($facultyId !== null, 403);
                $offerings = \App\Models\CourseOffering::whereHas('course', fn ($q) => $q->where('faculty_id', $facultyId))->pluck('id')->flip();
                $rows = $rows->filter(fn ($row) => $offerings->has($row['course_offering_id'] ?? 0));
            }
            if ($filter->tutorId !== null && $this->apiProxy->isModuleHttpEnabled('attendance')) {
                $allowedClasses = TeachingClass::query()->where('tutor_id', $filter->tutorId)
                    ->whereHas('courseOffering.course', fn ($course) => $course->where('faculty_id', $actor->admin->faculty_id))
                    ->pluck('id')->flip();
                $rows = $rows->filter(fn ($row) => $allowedClasses->has($row['class_id'] ?? 0));
            }
            if ($actor?->getRawOriginal('role') === 'tutor') {
                $allowed = $enrollmentRows->mapWithKeys(fn ($row) => [$row['class_id'].':'.$row['student_id'] => true]);
                $rows = $rows->filter(fn ($row) => $allowed->has(($row['class_id'] ?? '').':'.($row['student_id'] ?? '')));
            }
            $rows = $rows->map(function (array $row): array {
                $present = (int) ($row['present_count'] ?? 0);
                $late = (int) ($row['late_count'] ?? 0);
                $total = $present + $late + (int) ($row['absent_count'] ?? 0);

                return array_replace($row, ['total_sessions' => $total,
                    'attendance_percentage' => $total > 0 ? round(($present + $late) / $total * 100, 2) : null]);
            });

            $result = [
                'source' => 'module2_api',
                'records' => $rows->filter(fn ($row) => ($row['total_sessions'] ?? 0) > 0 || ($row['excused_count'] ?? 0) > 0)->values()->all(),
                'recent_sessions' => $payload['recent_sessions'] ?? [],
            ];
            if ($cacheKey !== null) {
                $this->batchSummaryCache[$cacheKey] = $result;
            }

            return $result;
        }

        if (! config('attendchain.integration.demo_fixtures', false)) {
            return ['source' => 'unavailable', 'records' => []];
        }

        $records = $enrollmentRows->map(function (array $row): array {
            $totalSessions = max(1, (int) ($row['completed_sessions'] ?: $row['total_scheduled_sessions'] ?: 10));
            $breakdown = $this->deterministicBreakdown(
                (string) $row['student_number'],
                (string) $row['course_code'],
                (string) $row['class_type'],
                $totalSessions
            );

            $totalSessions = $breakdown['present'] + $breakdown['late'] + $breakdown['absent'];
            $attended = $breakdown['present'] + $breakdown['late'];
            $rate = $totalSessions > 0 ? round(($attended / $totalSessions) * 100, 2) : null;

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

    private function remoteSummary(array $query): ?array
    {
        $query['limit'] = 500;
        $token = request()->bearerToken();
        $first = $this->apiProxy->get('attendance', 'summary', $query, null, $token);
        if (! ($first['pagination']['truncated'] ?? false)) {
            return $first;
        }

        // Older producers cannot page. Never calculate risk from a partial set.
        $pages = $first['pagination']['last_page'] ?? null;
        if (! is_int($pages) || $pages < 2 || ! is_array($first['records'] ?? null)) {
            return $first;
        }
        $rows = collect($first['records']);
        $total = $first['pagination']['total_groups'];
        for ($page = 2; $page <= $pages; $page++) {
            $next = $this->apiProxy->get('attendance', 'summary', ['page' => $page] + $query, null, $token);
            if (($next['pagination']['current_page'] ?? null) !== $page
                || ($next['pagination']['total_groups'] ?? null) !== $total
                || ! is_array($next['records'] ?? null)) {
                return $first;
            }
            $rows = $rows->concat($next['records']);
        }
        $groups = $rows->unique(fn ($row) => $row['student_id'].':'.$row['class_id'].':'.$row['academic_group_id']);
        if ($groups->count() === $total && $rows->count() === $total) {
            $first['records'] = $rows->values()->all();
            $first['pagination']['truncated'] = false;
        }

        return $first;
    }

    public function getStudentAttendanceDetail(int $studentId, ?int $academicTermId = null): array
    {
        $student = Student::query()->findOrFail($studentId);
        $schedule = $this->structureGateway->getStudentScheduleOverview($studentId, $academicTermId);
        $filter = new AnalyticsFilter(academicTermId: $academicTermId, studentId: $studentId);

        $allEnrollments = $this->structureGateway
            ->getEnrollmentRows($filter)
            ->where('student_id', $student->id)
            ->values();

        $summaryResult = $this->getAttendanceSummaries($filter, $allEnrollments);

        $courses = collect($summaryResult['records'])
            ->filter(fn ($row) => (int) ($row['student_id'] ?? 0) === (int) $student->id)
            ->groupBy('course_offering_id')
            ->map(function (Collection $items): array {
                $first = $items->first();
                $present = (int) $items->sum('present_count');
                $late = (int) $items->sum('late_count');
                $absent = (int) $items->sum('absent_count');
                $excused = (int) $items->sum('excused_count');
                $total = $present + $late + $absent;
                $percentage = $total > 0 ? round((($present + $late) / $total) * 100, 2) : null;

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
                ->filter(fn ($row) => (int) ($row['student_id'] ?? 0) === (int) $student->id)
                ->filter(fn ($row) => ($row['official_reportable'] ?? false) && empty($row['demonstration']))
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
