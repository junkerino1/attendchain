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
        // The Module 3 aggregate has no class-level authorization filter.
        if (request()->user()?->getRawOriginal('role') === 'tutor') {
            return ['source' => 'unavailable_scoped', 'leave_summary' => [], 'replacement_summary' => [], 'monthly_trends' => [], 'by_course' => []];
        }
        if ($this->apiProxy->isModuleHttpEnabled('leave')) {
            $remote = $this->apiProxy->get('leave', 'trends', $filter->toArray());
            if (is_array($remote) && isset($remote['leave_summary'])) {
                return array_merge(['source' => 'module3_api'], $remote);
            }
        }

        if (Schema::hasTable('leave_requests') && Schema::hasTable('leave_quotas') && Schema::hasTable('class_replacement_requests')) {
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

        if (Schema::hasTable('leave_requests') && Schema::hasTable('leave_quotas') && Schema::hasTable('class_replacement_requests')) {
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

    private function hasLiveModule3Records(): bool
    {
        if (! Schema::hasTable('leave_requests') || ! Schema::hasTable('leave_quotas')) {
            return false;
        }

        return LeaveRequest::query()->exists()
            || LeaveQuota::query()->exists()
            || (Schema::hasTable('class_replacement_requests') && ClassReplacementRequest::query()->exists());
    }
}
