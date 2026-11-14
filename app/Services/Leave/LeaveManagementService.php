<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Application service orchestrating student leave applications, quota ledger updates,
 *              State Pattern review transitions, Module 2 attendance excusal sync, Module 4 analytics
 *              trend aggregation, and Module 5 AWS SES / in-app notification dispatch.
 */

namespace App\Services\Leave;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\AcademicTerm;
use App\Models\ClassReplacementRequest;
use App\Models\CourseOffering;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\User;
use App\Patterns\Chain\Contexts\LeaveValidationContext;
use App\Patterns\Chain\Pipelines\LeaveApplicationValidationPipeline;
use App\Patterns\State\RequestStateContext;
use App\Patterns\Strategy\DTO\AnalyticsFilter;
use App\Services\Integration\AttendChainApiProxy;
use App\Services\Notifications\NotificationDispatchService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveManagementService
{
    public function __construct(
        private readonly LeaveAndReplacementSanitizer $sanitizer,
        private readonly LeaveApplicationValidationPipeline $validationPipeline,
        private readonly NotificationDispatchService $notificationService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
        private readonly AttendChainApiProxy $apiProxy,
    ) {
    }

    /**
     * Validate and submit a student leave application, reserving pending days in LeaveQuota.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submitLeaveApplication(User $actor, array $payload): LeaveRequest
    {
        $student = $this->resolveTargetStudent($actor, isset($payload['student_id']) ? (int) $payload['student_id'] : null);

        $context = new LeaveValidationContext(
            student: $student,
            leaveType: (string) $payload['leave_type'],
            startDate: (string) $payload['start_date'],
            endDate: (string) $payload['end_date'],
            academicTermId: isset($payload['academic_term_id']) ? (int) $payload['academic_term_id'] : null,
            courseOfferingId: isset($payload['course_offering_id']) ? (int) $payload['course_offering_id'] : null,
            classSessionId: isset($payload['class_session_id']) ? (int) $payload['class_session_id'] : null,
        );

        $this->validationPipeline->validate($context);

        if (! $context->isValid()) {
            throw ValidationException::withMessages($context->errors());
        }

        $cleanReason = $this->sanitizer->sanitizeText((string) $payload['reason'], 2000);
        if (mb_strlen($cleanReason) < 3) {
            throw ValidationException::withMessages([
                'reason' => ['Please provide a valid non-empty leave reason after sanitization.'],
            ]);
        }

        $cleanAttachmentName = $this->sanitizer->sanitizeAttachmentName($payload['attachment_name'] ?? null);
        $cleanAttachmentRef = $this->sanitizer->sanitizeAttachmentReference($payload['attachment_reference'] ?? null);

        return DB::transaction(function () use (
            $student,
            $context,
            $cleanReason,
            $cleanAttachmentName,
            $cleanAttachmentRef,
            $actor
        ): LeaveRequest {
            $quota = $context->resolvedQuota
                ?? LeaveQuota::resolveOrCreateForStudent($student->id, $context->resolvedAcademicTermId);

            $quota->increment('pending_days', $context->calculatedDays);

            $leaveRequest = LeaveRequest::query()->create([
                'reference_code' => $this->generateLeaveReferenceCode(),
                'student_id' => $student->id,
                'academic_term_id' => $context->resolvedAcademicTermId,
                'course_offering_id' => $context->resolvedCourseOfferingId,
                'class_session_id' => $context->classSessionId,
                'leave_type' => $context->leaveType,
                'start_date' => $context->startDate,
                'end_date' => $context->endDate,
                'total_days' => $context->calculatedDays,
                'reason' => $cleanReason,
                'attachment_name' => $cleanAttachmentName,
                'attachment_reference' => $cleanAttachmentRef,
                'status' => LeaveRequest::STATUS_PENDING,
                'metadata' => array_merge($context->metadata(), [
                    'submitted_by_user_id' => $actor->id,
                ]),
            ]);

            return $leaveRequest->load(['student', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);
        });
    }

    /**
     * Approve a pending LeaveRequest via State Pattern, commit quota usage, sync with Module 2 Attendance,
     * and dispatch Module 5 notifications to the student and linked parents.
     */
    public function approveLeaveRequest(
        LeaveRequest $leaveRequest,
        User $reviewer,
        ?string $remarks = null
    ): LeaveRequest {
        $cleanRemarks = $remarks !== null && trim($remarks) !== ''
            ? $this->sanitizer->sanitizeText($remarks, 1000)
            : 'Approved by Faculty Admin.';

        $stateContext = RequestStateContext::fromStatus($leaveRequest->status);
        $transition = $stateContext->approve($reviewer->id, $cleanRemarks);

        $updatedLeave = DB::transaction(function () use ($leaveRequest, $transition): LeaveRequest {
            $quota = LeaveQuota::resolveOrCreateForStudent(
                $leaveRequest->student_id,
                $leaveRequest->academic_term_id
            );

            $days = (int) $leaveRequest->total_days;
            $newPending = max(0, (int) $quota->pending_days - $days);
            $newUsed = (int) $quota->used_days + $days;

            $quota->update([
                'pending_days' => $newPending,
                'used_days' => $newUsed,
            ]);

            $syncResult = $this->syncExcusedAttendanceWithModule2($leaveRequest);

            $metadata = is_array($leaveRequest->metadata) ? $leaveRequest->metadata : [];
            $metadata['state_transition'] = $transition->toArray();
            $metadata['attendance_sync'] = $syncResult;

            $leaveRequest->update([
                'status' => $transition->newStatus,
                'reviewed_by_user_id' => $transition->reviewedByUserId,
                'review_remarks' => $transition->remarks,
                'reviewed_at' => $transition->transitionedAt,
                'attendance_synced_at' => now(),
                'metadata' => $metadata,
            ]);

            return $leaveRequest->fresh(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);
        });

        $this->dispatchLeaveDecisionNotifications($updatedLeave, 'approved');

        return $updatedLeave;
    }

    /**
     * Reject a pending LeaveRequest via State Pattern, release reserved pending quota days,
     * and notify the student and linked parents.
     */
    public function rejectLeaveRequest(
        LeaveRequest $leaveRequest,
        User $reviewer,
        string $remarks
    ): LeaveRequest {
        $cleanRemarks = $this->sanitizer->sanitizeText($remarks, 1000);
        if (mb_strlen($cleanRemarks) < 3) {
            throw ValidationException::withMessages([
                'review_remarks' => ['Please provide a valid rejection reason (at least 3 characters).'],
            ]);
        }

        $stateContext = RequestStateContext::fromStatus($leaveRequest->status);
        $transition = $stateContext->reject($reviewer->id, $cleanRemarks);

        $updatedLeave = DB::transaction(function () use ($leaveRequest, $transition): LeaveRequest {
            $quota = LeaveQuota::resolveOrCreateForStudent(
                $leaveRequest->student_id,
                $leaveRequest->academic_term_id
            );

            $days = (int) $leaveRequest->total_days;
            $quota->update([
                'pending_days' => max(0, (int) $quota->pending_days - $days),
            ]);

            $metadata = is_array($leaveRequest->metadata) ? $leaveRequest->metadata : [];
            $metadata['state_transition'] = $transition->toArray();

            $leaveRequest->update([
                'status' => $transition->newStatus,
                'reviewed_by_user_id' => $transition->reviewedByUserId,
                'review_remarks' => $transition->remarks,
                'reviewed_at' => $transition->transitionedAt,
                'metadata' => $metadata,
            ]);

            return $leaveRequest->fresh(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);
        });

        $this->dispatchLeaveDecisionNotifications($updatedLeave, 'rejected');

        return $updatedLeave;
    }

    /**
     * Cancel a pending LeaveRequest via State Pattern and release reserved pending quota days.
     */
    public function cancelLeaveRequest(
        LeaveRequest $leaveRequest,
        User $actor,
        ?string $reason = null
    ): LeaveRequest {
        $cleanReason = $reason !== null && trim($reason) !== ''
            ? $this->sanitizer->sanitizeText($reason, 1000)
            : 'Cancelled by applicant.';

        $stateContext = RequestStateContext::fromStatus($leaveRequest->status);
        $transition = $stateContext->cancel($cleanReason);

        return DB::transaction(function () use ($leaveRequest, $transition, $actor): LeaveRequest {
            $quota = LeaveQuota::resolveOrCreateForStudent(
                $leaveRequest->student_id,
                $leaveRequest->academic_term_id
            );

            $days = (int) $leaveRequest->total_days;
            $quota->update([
                'pending_days' => max(0, (int) $quota->pending_days - $days),
            ]);

            $metadata = is_array($leaveRequest->metadata) ? $leaveRequest->metadata : [];
            $metadata['state_transition'] = array_merge($transition->toArray(), [
                'cancelled_by_user_id' => $actor->id,
            ]);

            $leaveRequest->update([
                'status' => $transition->newStatus,
                'review_remarks' => $transition->remarks,
                'cancelled_at' => $transition->transitionedAt,
                'metadata' => $metadata,
            ]);

            return $leaveRequest->fresh(['student', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);
        });
    }

    /**
     * Build student leave quota and request overview for both Module 3 endpoints and Module 5 Parent Portal.
     *
     * @return array{source: string, quota: array<string, mixed>, requests: array<int, array<string, mixed>>}
     */
    public function getStudentLeaveOverview(Student $student, ?int $academicTermId = null): array
    {
        $resolvedTermId = $academicTermId
            ?? AcademicTerm::query()->orderByDesc('start_date')->value('id');

        $quota = LeaveQuota::resolveOrCreateForStudent($student->id, $resolvedTermId);

        $requestsQuery = LeaveRequest::query()
            ->with(['courseOffering.course', 'academicTerm', 'classSession'])
            ->where('student_id', $student->id)
            ->orderByDesc('start_date')
            ->orderByDesc('id');

        if ($academicTermId !== null) {
            $requestsQuery->where('academic_term_id', $academicTermId);
        }

        $requests = $requestsQuery->get();

        $medicalUsed = (int) $requests
            ->where('leave_type', LeaveRequest::TYPE_MEDICAL)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->sum('total_days');

        $emergencyUsed = (int) $requests
            ->where('leave_type', LeaveRequest::TYPE_COMPASSIONATE)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->sum('total_days');

        return [
            'source' => 'eloquent_module3',
            'quota' => [
                'academic_term_id' => $quota->academic_term_id,
                'annual_limit' => $quota->effectiveTotalLimit(),
                'medical_limit' => (int) $quota->medical_limit,
                'emergency_limit' => (int) $quota->emergency_limit,
                'used' => (int) $quota->used_days,
                'pending' => (int) $quota->pending_days,
                'remaining' => $quota->remainingDays(),
                'medical_used' => $medicalUsed,
                'emergency_used' => $emergencyUsed,
            ],
            'requests' => $requests->map(fn (LeaveRequest $item): array => [
                'id' => $item->id,
                'reference_code' => $item->reference_code,
                'leave_type' => LeaveRequest::humanReadableType($item->leave_type),
                'leave_type_code' => $item->leave_type,
                'course_code' => $item->courseOffering?->course?->code ?? 'ALL',
                'course_name' => $item->courseOffering?->course?->name ?? 'All Enrolled Courses',
                'start_date' => $item->start_date?->toDateString(),
                'end_date' => $item->end_date?->toDateString(),
                'total_days' => (int) $item->total_days,
                'reason' => $item->reason,
                'status' => $item->status,
                'review_remarks' => $item->review_remarks,
                'reviewed_at' => $item->reviewed_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Build live Eloquent leave and class-replacement analytics trends for Module 4 Strategy Engine.
     *
     * @return array{source: string, leave_summary: array<string, mixed>, replacement_summary: array<string, mixed>, monthly_trends: array<int, array<string, mixed>>, by_course: array<int, array<string, mixed>>}
     */
    public function buildAnalyticsTrends(AnalyticsFilter $filter): array
    {
        $offeringsQuery = CourseOffering::query()
            ->with(['course:id,code,name', 'academicTerm:id,code']);

        if ($filter->academicTermId !== null) {
            $offeringsQuery->where('academic_term_id', $filter->academicTermId);
        }
        if ($filter->courseOfferingId !== null) {
            $offeringsQuery->where('id', $filter->courseOfferingId);
        }

        $offerings = $offeringsQuery->orderBy('offering_code')->get();
        $offeringIds = $offerings->pluck('id')->all();

        $leaveQuery = LeaveRequest::query();
        $replacementQuery = ClassReplacementRequest::query();

        if ($filter->academicTermId !== null) {
            $leaveQuery->where('academic_term_id', $filter->academicTermId);
            $replacementQuery->whereIn('course_offering_id', $offeringIds);
        }
        if ($filter->courseOfferingId !== null) {
            $leaveQuery->where('course_offering_id', $filter->courseOfferingId);
            $replacementQuery->where('course_offering_id', $filter->courseOfferingId);
        }
        if ($filter->dateFrom !== null) {
            $leaveQuery->whereDate('start_date', '>=', $filter->dateFrom);
            $replacementQuery->whereDate('proposed_date', '>=', $filter->dateFrom);
        }
        if ($filter->dateTo !== null) {
            $leaveQuery->whereDate('end_date', '<=', $filter->dateTo);
            $replacementQuery->whereDate('proposed_date', '<=', $filter->dateTo);
        }

        $allLeaves = $leaveQuery->get();
        $allReplacements = $replacementQuery->get();

        $totalLeaves = $allLeaves->count();
        $approvedLeaves = $allLeaves->where('status', LeaveRequest::STATUS_APPROVED)->count();
        $rejectedLeaves = $allLeaves->where('status', LeaveRequest::STATUS_REJECTED)->count();
        $pendingLeaves = $allLeaves->where('status', LeaveRequest::STATUS_PENDING)->count();

        $totalReplacements = $allReplacements->count();
        $approvedReplacements = $allReplacements->where('status', ClassReplacementRequest::STATUS_APPROVED)->count();
        $pendingReplacements = $allReplacements->where('status', ClassReplacementRequest::STATUS_PENDING)->count();

        $studentQuotas = LeaveQuota::query()
            ->whereNotNull('student_id')
            ->when($filter->academicTermId !== null, fn ($q) => $q->where('academic_term_id', $filter->academicTermId))
            ->get();

        $avgQuotaUtil = 0.0;
        if ($studentQuotas->isNotEmpty()) {
            $avgQuotaUtil = round((float) $studentQuotas->avg(function (LeaveQuota $q): float {
                $limit = $q->effectiveTotalLimit();

                return $limit > 0 ? (($q->used_days + $q->pending_days) / $limit) * 100 : 0.0;
            }), 2);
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

        $uniqueMonths = $months->unique()->sort()->values();
        if ($uniqueMonths->isEmpty()) {
            $uniqueMonths = collect(['2026-10', '2026-11']);
        }

        $monthlyTrends = $uniqueMonths->map(function (string $month) use ($allLeaves, $allReplacements): array {
            return [
                'month' => $month,
                'leave_requests' => $allLeaves->filter(
                    fn (LeaveRequest $l) => $l->start_date?->format('Y-m') === $month
                )->count(),
                'replacements' => $allReplacements->filter(
                    fn (ClassReplacementRequest $r) => $r->proposed_date?->format('Y-m') === $month
                )->count(),
            ];
        })->values()->all();

        return [
            'source' => 'eloquent_module3',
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

    private function resolveTargetStudent(User $actor, ?int $requestedStudentId): Student
    {
        $role = $this->userAccessGateway->resolveRole($actor);

        if ($role === 'faculty_admin' && $requestedStudentId !== null) {
            return Student::query()->findOrFail($requestedStudentId);
        }

        $ownStudent = Student::query()->where('user_id', $actor->id)->first();

        if ($ownStudent === null) {
            throw ValidationException::withMessages([
                'student_id' => ['No student profile is linked to the authenticated user account.'],
            ]);
        }

        if ($requestedStudentId !== null && (int) $ownStudent->id !== (int) $requestedStudentId) {
            abort(403, 'Forbidden. Students may only submit leave applications for their own student profile.');
        }

        return $ownStudent;
    }

    /**
     * Consume Module 2 Attendance Web Service when enabled to mark approved leave dates as excused.
     *
     * @return array<string, mixed>
     */
    private function syncExcusedAttendanceWithModule2(LeaveRequest $leaveRequest): array
    {
        $payload = [
            'leave_request_id' => $leaveRequest->id,
            'reference_code' => $leaveRequest->reference_code,
            'student_id' => $leaveRequest->student_id,
            'course_offering_id' => $leaveRequest->course_offering_id,
            'class_session_id' => $leaveRequest->class_session_id,
            'start_date' => $leaveRequest->start_date?->toDateString(),
            'end_date' => $leaveRequest->end_date?->toDateString(),
            'outcome' => 'excused',
        ];

        if ($this->apiProxy->isModuleHttpEnabled('attendance')) {
            $remote = $this->apiProxy->post('attendance', 'excuse_leave', $payload);
            if (is_array($remote)) {
                return [
                    'source' => 'module2_api',
                    'synced' => true,
                    'response' => $remote,
                ];
            }
        }

        return [
            'source' => 'local_event_recorded',
            'synced' => true,
            'outcome' => 'excused',
        ];
    }

    private function dispatchLeaveDecisionNotifications(LeaveRequest $leaveRequest, string $decision): void
    {
        $student = $leaveRequest->student;
        if ($student === null) {
            return;
        }

        $student->loadMissing('user');
        $courseCode = $leaveRequest->courseOffering?->course?->code
            ?? $leaveRequest->courseOffering?->offering_code
            ?? 'General';

        $decisionTitle = ucfirst($decision);
        $typeLabel = LeaveRequest::humanReadableType($leaveRequest->leave_type);
        $subject = "Leave Application {$decisionTitle}: {$leaveRequest->reference_code} ({$courseCode})";
        $message = sprintf(
            "Student %s (%s) %s application (%s, %s to %s, %d day(s)) has been %s. Remarks: %s",
            $student->name,
            $student->student_number,
            $typeLabel,
            $leaveRequest->reference_code,
            $leaveRequest->start_date?->toDateString(),
            $leaveRequest->end_date?->toDateString(),
            (int) $leaveRequest->total_days,
            strtoupper($decision),
            (string) ($leaveRequest->review_remarks ?? 'N/A')
        );

        $metadata = [
            'reference_code' => $leaveRequest->reference_code,
            'decision' => $decision,
            'leave_type' => $leaveRequest->leave_type,
            'total_days' => (int) $leaveRequest->total_days,
            'course_code' => $courseCode,
        ];

        if ($student->user !== null) {
            $this->notificationService->dispatchToUser(
                recipient: $student->user,
                eventType: NotificationRecord::EVENT_LEAVE_DECISION,
                subject: $subject,
                message: $message,
                channel: NotificationRecord::CHANNEL_BOTH,
                studentId: $student->id,
                courseOfferingId: $leaveRequest->course_offering_id,
                academicTermId: $leaveRequest->academic_term_id,
                leaveRequestId: $leaveRequest->id,
                metadata: $metadata,
            );
        }

        $linkedParents = $this->userAccessGateway->getLinkedParentsForStudent($student);
        foreach ($linkedParents as $parentUser) {
            $this->notificationService->dispatchToUser(
                recipient: $parentUser,
                eventType: NotificationRecord::EVENT_LEAVE_DECISION,
                subject: $subject,
                message: $message,
                channel: NotificationRecord::CHANNEL_BOTH,
                studentId: $student->id,
                courseOfferingId: $leaveRequest->course_offering_id,
                academicTermId: $leaveRequest->academic_term_id,
                leaveRequestId: $leaveRequest->id,
                metadata: array_merge($metadata, ['audience' => 'parent']),
            );
        }
    }

    private function generateLeaveReferenceCode(): string
    {
        $prefix = 'LV-'.now()->format('Ym').'-';
        $nextSeq = LeaveRequest::query()->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $exists = LeaveRequest::query()->where('reference_code', $candidate)->exists();
            $nextSeq++;
        } while ($exists);

        return $candidate;
    }
}
