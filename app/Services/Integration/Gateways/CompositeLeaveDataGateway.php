<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Composite gateway for leave and class-replacement analytics data. Consumes Module 3
 *              REST API when enabled, or returns deterministic fallback figures aligned to Module 1 courses.
 */

namespace App\Services\Integration\Gateways;

use App\Contracts\Integration\LeaveDataGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\Models\ClassReplacementRequest;
use App\Models\CourseOffering;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\TeachingClass;
use App\Services\Integration\AttendChainApiProxy;
use App\Services\Leave\LeaveManagementService;
use Illuminate\Support\Facades\Schema;

class CompositeLeaveDataGateway implements LeaveDataGatewayInterface
{
    public function __construct(
        private readonly AttendChainApiProxy $apiProxy
    ) {
    }

    public function getLeaveAndReplacementTrends(AnalyticsFilter $filter): array
    {
        if ($filter->tutorId !== null) {
            $facultyId = request()->user()->admin->faculty_id;
            if ($this->apiProxy->isModuleHttpEnabled('leave')) {
                $remote = $this->apiProxy->get('leave', 'trends', $filter->toArray() + ['reporting_faculty_id' => $facultyId]);

                return is_array($remote) && isset($remote['leave_summary'])
                    ? $remote : $this->unavailableScopedResponse();
            }

            return $this->hasModule3Tables() ? $this->buildTutorScopedTrends($filter, $filter->tutorId, $facultyId)
                : $this->unavailableScopedResponse();
        }

        if (request()->user()?->getRawOriginal('role') === 'tutor') {
            if (! $this->apiProxy->isModuleHttpEnabled('leave') && $this->hasModule3Tables()) {
                return $this->buildTutorScopedTrends($filter, (int) request()->user()->tutor?->id);
            }

            return $this->unavailableScopedResponse();
        }
        if ($this->apiProxy->isModuleHttpEnabled('leave')) {
            $remote = $this->apiProxy->get('leave', 'trends', $filter->toArray());
            if (is_array($remote) && isset($remote['leave_summary'])) {
                return array_merge(['source' => 'module3_api'], $remote);
            }
        }

        if ($this->hasModule3Tables()) {
            /** @var LeaveManagementService $leaveService */
            $leaveService = app(LeaveManagementService::class);

            return $leaveService->buildAnalyticsTrends($filter);
        }

        if (! config('attendchain.integration.demo_fixtures', false)) {
            return ['source' => 'unavailable', 'leave_summary' => [], 'replacement_summary' => [], 'monthly_trends' => [], 'by_course' => []];
        }

        $offeringsQuery = CourseOffering::query()
            ->with(['course:id,code,name', 'academicTerm:id,code']);

        if ($filter->academicTermId !== null) {
            $offeringsQuery->where('academic_term_id', $filter->academicTermId);
        }
        if ($filter->courseOfferingId !== null) {
            $offeringsQuery->where('id', $filter->courseOfferingId);
        }

        $offerings = $offeringsQuery->orderBy('offering_code')->get();

        $byCourse = [];
        $totalLeaves = 0;
        $approvedLeaves = 0;
        $rejectedLeaves = 0;
        $pendingLeaves = 0;
        $totalReplacements = 0;
        $approvedReplacements = 0;
        $pendingReplacements = 0;

        foreach ($offerings as $offering) {
            $hash = abs(crc32($offering->offering_code));
            $leaveCount = 3 + ($hash % 6);
            $approved = (int) floor($leaveCount * 0.65);
            $rejected = (int) floor($leaveCount * 0.15);
            $pending = max(0, $leaveCount - $approved - $rejected);

            $repTotal = 1 + ($hash % 3);
            $repApproved = max(0, $repTotal - 1);
            $repPending = $repTotal - $repApproved;

            $totalLeaves += $leaveCount;
            $approvedLeaves += $approved;
            $rejectedLeaves += $rejected;
            $pendingLeaves += $pending;
            $totalReplacements += $repTotal;
            $approvedReplacements += $repApproved;
            $pendingReplacements += $repPending;

            $byCourse[] = [
                'course_offering_id' => $offering->id,
                'offering_code' => $offering->offering_code,
                'course_code' => $offering->course?->code ?? '',
                'course_name' => $offering->course?->name ?? '',
                'term_code' => $offering->academicTerm?->code ?? '',
                'leave_requests_total' => $leaveCount,
                'leave_approved' => $approved,
                'leave_rejected' => $rejected,
                'leave_pending' => $pending,
                'replacement_requests_total' => $repTotal,
                'replacement_approved' => $repApproved,
                'replacement_pending' => $repPending,
            ];
        }

        return [
            'source' => 'stub_fixture',
            'leave_summary' => [
                'total' => $totalLeaves,
                'approved' => $approvedLeaves,
                'rejected' => $rejectedLeaves,
                'pending' => $pendingLeaves,
                'approval_rate' => $totalLeaves > 0 ? round(($approvedLeaves / $totalLeaves) * 100, 2) : 0.0,
                'avg_quota_utilization_pct' => 42.5,
            ],
            'replacement_summary' => [
                'total' => $totalReplacements,
                'approved' => $approvedReplacements,
                'pending' => $pendingReplacements,
                'approval_rate' => $totalReplacements > 0 ? round(($approvedReplacements / $totalReplacements) * 100, 2) : 0.0,
            ],
            'monthly_trends' => [
                ['month' => '2026-09', 'leave_requests' => (int) ceil($totalLeaves * 0.25), 'replacements' => (int) ceil($totalReplacements * 0.25)],
                ['month' => '2026-10', 'leave_requests' => (int) ceil($totalLeaves * 0.40), 'replacements' => (int) ceil($totalReplacements * 0.45)],
                ['month' => '2026-11', 'leave_requests' => max(0, $totalLeaves - (int) ceil($totalLeaves * 0.65)), 'replacements' => max(0, $totalReplacements - (int) ceil($totalReplacements * 0.70))],
            ],
            'by_course' => $byCourse,
        ];
    }

    public function getStudentLeaveOverview(int $studentId, ?int $academicTermId = null): array
    {
        $student = Student::query()->findOrFail($studentId);

        if ($this->apiProxy->isModuleHttpEnabled('leave')) {
            $remote = $this->apiProxy->get(
                'leave',
                'student_leaves',
                ['academic_term_id' => $academicTermId],
                (string) $student->id
            );
            if (is_array($remote) && isset($remote['requests'])) {
                return array_merge(['source' => 'module3_api'], $remote);
            }
        }

        if ($this->hasModule3Tables()) {
            /** @var LeaveManagementService $leaveService */
            $leaveService = app(LeaveManagementService::class);

            return $leaveService->getStudentLeaveOverview($student, $academicTermId);
        }

        if (! config('attendchain.integration.demo_fixtures', false)) {
            return ['source' => 'unavailable', 'quota' => null, 'requests' => []];
        }
        return [
            'source' => 'stub_fixture',
            'quota' => [
                'annual_limit' => 10,
                'used' => 2,
                'remaining' => 8,
            ],
            'requests' => [
                [
                    'leave_type' => 'Medical Leave',
                    'start_date' => '2026-10-14',
                    'end_date' => '2026-10-14',
                    'reason' => 'Clinic medical consultation (MC attached)',
                    'status' => 'approved',
                ],
                [
                    'leave_type' => 'Compassionate / Emergency',
                    'start_date' => '2026-11-05',
                    'end_date' => '2026-11-05',
                    'reason' => 'Family emergency travel',
                    'status' => 'pending',
                ],
            ],
        ];
    }

    private function hasModule3Tables(): bool
    {
        return Schema::hasTable('leave_requests') && Schema::hasTable('leave_quotas') && Schema::hasTable('class_replacement_requests');
    }

    /**
     * @return array{source: string, leave_summary: array<string, mixed>, replacement_summary: array<string, mixed>, monthly_trends: array<int, array<string, mixed>>, by_course: array<int, array<string, mixed>>}
     */
    private function unavailableScopedResponse(): array
    {
        return [
            'source' => 'unavailable_scoped',
            'leave_summary' => [],
            'replacement_summary' => [],
            'monthly_trends' => [],
            'by_course' => [],
        ];
    }

    /**
     * Compute strictly tutor-scoped leave and class-replacement analytics from live Module 3 tables.
     *
     * @return array{source: string, leave_summary: array<string, mixed>, replacement_summary: array<string, mixed>, monthly_trends: array<int, array<string, mixed>>, by_course: array<int, array<string, mixed>>}
     */
    public function buildTutorScopedTrends(AnalyticsFilter $filter, int $tutorId, ?int $reportingFacultyId = null): array
    {
        if ($tutorId <= 0) {
            return $this->unavailableScopedResponse();
        }

        $classesQuery = TeachingClass::query()
            ->where('tutor_id', $tutorId)
            ->with([
                'courseOffering.course:id,code,name',
                'courseOffering.academicTerm:id,code',
                'academicGroups.students:id',
                'timetableSlots.classSessions:id,timetable_slot_id',
            ]);

        if ($filter->academicTermId !== null) {
            $classesQuery->whereHas('courseOffering', static function ($q) use ($filter): void {
                $q->where('academic_term_id', $filter->academicTermId);
            });
        }
        if ($filter->courseOfferingId !== null) {
            $classesQuery->where('course_offering_id', $filter->courseOfferingId);
        }
        if ($filter->facultyId !== null) {
            $classesQuery->whereHas('courseOffering.course', static function ($q) use ($filter): void {
                $q->where('faculty_id', $filter->facultyId);
            });
        }

        if ($reportingFacultyId !== null) {
            $classesQuery->whereHas('courseOffering.course', fn ($course) => $course->where('faculty_id', $reportingFacultyId));
        }

        $classes = $classesQuery->get();

        /** @var array<int, array<int, int>> $offeringStudentIds */
        $offeringStudentIds = [];
        /** @var array<int, true> $allStudentLookup */
        $allStudentLookup = [];
        /** @var array<int, true> $allowedSessionLookup */
        $allowedSessionLookup = [];
        /** @var array<int, CourseOffering> $offeringsById */
        $offeringsById = [];

        foreach ($classes as $teachingClass) {
            $offering = $teachingClass->courseOffering;
            if ($offering === null) {
                continue;
            }

            $offeringId = (int) $offering->id;
            $offeringsById[$offeringId] = $offering;
            $offeringStudentIds[$offeringId] ??= [];

            foreach ($teachingClass->academicGroups as $group) {
                foreach ($group->students as $student) {
                    $sid = (int) $student->id;
                    $offeringStudentIds[$offeringId][$sid] = $sid;
                    $allStudentLookup[$sid] = true;
                }
            }

            foreach ($teachingClass->timetableSlots as $slot) {
                foreach ($slot->classSessions as $session) {
                    $allowedSessionLookup[(int) $session->id] = true;
                }
            }
        }

        foreach ($offeringStudentIds as $offeringId => $studentMap) {
            $offeringStudentIds[$offeringId] = array_values($studentMap);
        }

        $offerings = collect($offeringsById)->sortBy('offering_code')->values();
        $offeringIds = $offerings->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $allTutorStudentIds = array_keys($allStudentLookup);

        if ($offeringIds === []) {
            $allLeaves = collect();
        } else {
            $leaveQuery = LeaveRequest::query()->whereIn('course_offering_id', $offeringIds);
            if ($filter->academicTermId !== null) {
                $leaveQuery->where('academic_term_id', $filter->academicTermId);
            }
            if ($filter->dateFrom !== null) {
                $leaveQuery->whereDate('start_date', '>=', $filter->dateFrom);
            }
            if ($filter->dateTo !== null) {
                $leaveQuery->whereDate('end_date', '<=', $filter->dateTo);
            }

            $allLeaves = $leaveQuery->get()->filter(
                static function (LeaveRequest $leave) use ($offeringStudentIds, $allowedSessionLookup): bool {
                    $offeringId = (int) $leave->course_offering_id;
                    $allowedStudents = $offeringStudentIds[$offeringId] ?? [];
                    if (! in_array((int) $leave->student_id, $allowedStudents, true)) {
                        return false;
                    }

                    return $leave->class_session_id === null
                        || isset($allowedSessionLookup[(int) $leave->class_session_id]);
                }
            )->values();
        }

        $hasScopeFilters = $filter->academicTermId !== null
            || $filter->courseOfferingId !== null
            || $filter->facultyId !== null
            || $reportingFacultyId !== null;

        if (! Schema::hasTable('class_replacement_requests') || ($offeringIds === [] && $hasScopeFilters)) {
            $allReplacements = collect();
        } else {
            $replacementQuery = ClassReplacementRequest::query()->where('tutor_id', $tutorId);
            if ($offeringIds !== []) {
                $replacementQuery->whereIn('course_offering_id', $offeringIds);
            }
            if ($filter->dateFrom !== null) {
                $replacementQuery->whereDate('proposed_date', '>=', $filter->dateFrom);
            }
            if ($filter->dateTo !== null) {
                $replacementQuery->whereDate('proposed_date', '<=', $filter->dateTo);
            }

            $allReplacements = $replacementQuery->get();
        }

        $totalLeaves = $allLeaves->count();
        $approvedLeaves = $allLeaves->where('status', LeaveRequest::STATUS_APPROVED)->count();
        $rejectedLeaves = $allLeaves->where('status', LeaveRequest::STATUS_REJECTED)->count();
        $pendingLeaves = $allLeaves->where('status', LeaveRequest::STATUS_PENDING)->count();

        $totalReplacements = $allReplacements->count();
        $approvedReplacements = $allReplacements->where('status', ClassReplacementRequest::STATUS_APPROVED)->count();
        $pendingReplacements = $allReplacements->where('status', ClassReplacementRequest::STATUS_PENDING)->count();

        $avgQuotaUtil = 0.0;
        if ($allTutorStudentIds !== [] && Schema::hasTable('leave_quotas')) {
            $studentQuotas = LeaveQuota::query()
                ->whereIn('student_id', $allTutorStudentIds)
                ->when($filter->academicTermId !== null, fn ($q) => $q->where('academic_term_id', $filter->academicTermId))
                ->get();

            if ($studentQuotas->isNotEmpty()) {
                $avgQuotaUtil = round((float) $studentQuotas->avg(static function (LeaveQuota $q): float {
                    $limit = $q->effectiveTotalLimit();

                    return $limit > 0 ? (($q->used_days + $q->pending_days) / $limit) * 100 : 0.0;
                }), 2);
            }
        }

        $byCourse = [];
        foreach ($offerings as $offering) {
            $courseLeaves = $allLeaves->where('course_offering_id', $offering->id);
            $courseReps = $allReplacements->where('course_offering_id', $offering->id);

            $byCourse[] = [
                'course_offering_id' => $offering->id,
                'offering_code' => $offering->offering_code,
                'course_code' => $offering->course?->code ?? '',
                'course_name' => $offering->course?->name ?? '',
                'term_code' => $offering->academicTerm?->code ?? '',
                'leave_requests_total' => $courseLeaves->count(),
                'leave_approved' => $courseLeaves->where('status', LeaveRequest::STATUS_APPROVED)->count(),
                'leave_rejected' => $courseLeaves->where('status', LeaveRequest::STATUS_REJECTED)->count(),
                'leave_pending' => $courseLeaves->where('status', LeaveRequest::STATUS_PENDING)->count(),
                'replacement_requests_total' => $courseReps->count(),
                'replacement_approved' => $courseReps->where('status', ClassReplacementRequest::STATUS_APPROVED)->count(),
                'replacement_pending' => $courseReps->where('status', ClassReplacementRequest::STATUS_PENDING)->count(),
            ];
        }

        $months = collect();
        foreach ($allLeaves as $leave) {
            if ($leave->start_date !== null) {
                $months->push($leave->start_date->format('Y-m'));
            }
        }
        foreach ($allReplacements as $rep) {
            if ($rep->proposed_date !== null) {
                $months->push($rep->proposed_date->format('Y-m'));
            }
        }

        $monthlyTrends = $months->unique()->sort()->values()->map(
            static function (string $month) use ($allLeaves, $allReplacements): array {
                return [
                    'month' => $month,
                    'leave_requests' => $allLeaves->filter(
                        static fn (LeaveRequest $l): bool => $l->start_date?->format('Y-m') === $month
                    )->count(),
                    'replacements' => $allReplacements->filter(
                        static fn (ClassReplacementRequest $r): bool => $r->proposed_date?->format('Y-m') === $month
                    )->count(),
                ];
            }
        )->values()->all();

        return [
            'source' => 'eloquent_module3_tutor_scoped',
            'leave_summary' => [
                'total' => $totalLeaves,
                'approved' => $approvedLeaves,
                'rejected' => $rejectedLeaves,
                'pending' => $pendingLeaves,
                'approval_rate' => $totalLeaves > 0 ? round(($approvedLeaves / $totalLeaves) * 100, 2) : 0.0,
                'avg_quota_utilization_pct' => $avgQuotaUtil,
            ],
            'replacement_summary' => [
                'total' => $totalReplacements,
                'approved' => $approvedReplacements,
                'pending' => $pendingReplacements,
                'approval_rate' => $totalReplacements > 0 ? round(($approvedReplacements / $totalReplacements) * 100, 2) : 0.0,
            ],
            'monthly_trends' => $monthlyTrends,
            'by_course' => $byCourse,
        ];
    }
}
