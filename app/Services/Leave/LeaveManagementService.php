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
use App\Models\ClassSessionRequest;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\Tutor;
use App\Models\User;
use App\Patterns\State\RequestStateContext;
use App\DTOs\AnalyticsFilter;
use App\Services\Integration\AttendChainApiProxy;
use App\Services\Notifications\NotificationDispatchService;
use App\Services\Storage\S3MediaStorageService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LeaveManagementService
{
    public function __construct(
        private readonly LeaveAndReplacementSanitizer $sanitizer,
        private readonly NotificationDispatchService $notificationService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
        private readonly AttendChainApiProxy $apiProxy,
        private readonly ?S3MediaStorageService $mediaStorage = null,
    ) {
    }

    /**
     * Validate and submit a student leave application, reserving pending days in LeaveQuota.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submitLeaveApplication(
        User $actor,
        array $payload,
        ?UploadedFile $attachmentFile = null
    ): LeaveRequest {
        $student = $this->resolveTargetStudent($actor, isset($payload['student_id']) ? (int) $payload['student_id'] : null);

        $validated = $this->validateLeaveApplication($student, $payload);

        $cleanReason = $this->sanitizer->sanitizeText((string) $payload['reason'], 2000);
        if (mb_strlen($cleanReason) < 3) {
            throw ValidationException::withMessages([
                'reason' => ['Please provide a valid non-empty leave reason after sanitization.'],
            ]);
        }

        $cleanAttachmentName = $this->sanitizer->sanitizeAttachmentName($payload['attachment_name'] ?? null);
        // Only an upload handled by this request may create a downloadable attachment path.
        $cleanAttachmentRef = null;
        $attachmentMeta = [];
        $storedPath = null;
        $storedDisk = null;

        if ($attachmentFile !== null) {
            $disk = (string) config('attendchain.storage.attachments_disk', config('filesystems.default', 'local'));
            $storageService = $this->mediaStorage ?? app(S3MediaStorageService::class);
            $stored = $storageService->storeUploadedFile(
                file: $attachmentFile,
                directory: 'leave-attachments',
                mode: S3MediaStorageService::MODE_LEAVE_ATTACHMENT,
                fieldName: 'attachment',
                diskOverride: $disk,
            );

            $storedPath = $stored['path'];
            $storedDisk = $stored['disk'];
            $originalSanitized = $this->sanitizer->sanitizeAttachmentName($attachmentFile->getClientOriginalName());
            $cleanAttachmentName = $originalSanitized ?? basename($storedPath);
            $cleanAttachmentRef = $storedPath;
            $attachmentMeta = [
                'attachment' => [
                    'disk' => $stored['disk'],
                    'path' => $storedPath,
                    'mime_type' => $stored['mime_type'],
                    'size_bytes' => $stored['size_bytes'],
                    'category' => $stored['category'],
                ],
            ];
        }

        try {
            return DB::transaction(function () use (
                $student,
                $validated,
                $cleanReason,
                $cleanAttachmentName,
                $cleanAttachmentRef,
                $attachmentMeta,
                $actor
            ): LeaveRequest {
                /** @var LeaveQuota $quota */
                $quota = $validated['quota'];
                $days = $validated['calculatedDays'];

                if ($this->usesGeneralQuotaPool($validated['leaveType'])) {
                    $quota->increment('pending_days', $days);
                }

                $leaveRequest = LeaveRequest::query()->create([
                    'reference_code' => $this->generateLeaveReferenceCode(),
                    'student_id' => $student->id,
                    'academic_term_id' => $validated['resolvedAcademicTermId'],
                    'course_offering_id' => $validated['resolvedCourseOfferingId'],
                    'class_session_id' => $validated['classSessionId'],
                    'leave_type' => $validated['leaveType'],
                    'start_date' => $validated['startDate'],
                    'end_date' => $validated['endDate'],
                    'total_days' => $days,
                    'reason' => $cleanReason,
                    'attachment_name' => $cleanAttachmentName,
                    'attachment_reference' => $cleanAttachmentRef,
                    'status' => LeaveRequest::STATUS_PENDING,
                    'metadata' => array_merge($validated['metadata'], $attachmentMeta, [
                        'submitted_by_user_id' => $actor->id,
                    ]),
                ]);

                return $leaveRequest->load(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);
            });
        } catch (\Throwable $exception) {
            if (is_string($storedPath) && $storedPath !== '' && is_string($storedDisk)) {
                ($this->mediaStorage ?? app(S3MediaStorageService::class))->deleteQuietly($storedDisk, $storedPath);
            }

            throw $exception;
        }
    }

    /**
     * Validate student leave application date windows, course/session enrollment,
     * duplicate/overlapping requests, and quota balance limits.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     calculatedDays: int,
     *     resolvedAcademicTermId: int|null,
     *     resolvedCourseOfferingId: int|null,
     *     classSessionId: int|null,
     *     leaveType: string,
     *     startDate: string,
     *     endDate: string,
     *     quota: LeaveQuota,
     *     metadata: array<string, mixed>
     * }
     *
     * @throws ValidationException
     */
    public function validateLeaveApplication(Student $student, array $payload): array
    {
        $errors = [];
        $startDateStr = (string) ($payload['start_date'] ?? '');
        $endDateStr = (string) ($payload['end_date'] ?? '');
        $leaveType = (string) ($payload['leave_type'] ?? '');
        $academicTermId = isset($payload['academic_term_id']) ? (int) $payload['academic_term_id'] : null;
        $courseOfferingId = isset($payload['course_offering_id']) ? (int) $payload['course_offering_id'] : null;
        $classSessionId = isset($payload['class_session_id']) ? (int) $payload['class_session_id'] : null;

        $start = Carbon::parse($startDateStr)->startOfDay();
        $end = Carbon::parse($endDateStr)->startOfDay();

        if ($end->lt($start)) {
            $errors['end_date'][] = 'The end date must be on or after the start date.';
        }

        $days = (int) $start->diffInDays($end) + 1;
        if ($days < 1 || $days > 30) {
            $errors['end_date'][] = 'A single leave application must span between 1 and 30 days.';
        }

        $resolvedAcademicTermId = $academicTermId;
        $resolvedCourseOfferingId = $courseOfferingId;

        // If a specific ClassSession is provided, resolve its course offering and term
        if ($classSessionId !== null) {
            $session = ClassSession::query()
                ->with('timetableSlot.class.courseOffering')
                ->find($classSessionId);

            if ($session === null) {
                $errors['class_session_id'][] = 'The selected class session does not exist.';
            } else {
                if ($session->status === 'cancelled') {
                    $errors['class_session_id'][] = 'Cannot apply for leave on a cancelled class session.';
                }

                if ($session->session_date !== null) {
                    $sessionDate = Carbon::parse($session->session_date)->startOfDay();
                    if ($sessionDate->lt($start) || $sessionDate->gt($end)) {
                        $errors['class_session_id'][] = 'The selected class session date must fall within the leave start and end dates.';
                    }
                }

                $teachingClass = $session->timetableSlot?->class;
                if ($teachingClass !== null) {
                    $isInClassGroup = $student->academicGroups()
                        ->whereHas('classes', function ($q) use ($teachingClass): void {
                            $q->where('classes.id', $teachingClass->id);
                        })
                        ->exists();

                    if (! $isInClassGroup) {
                        $errors['class_session_id'][] = 'Student is not assigned to the academic group for this class session.';
                    }
                }

                $offering = $teachingClass?->courseOffering;
                if ($offering !== null) {
                    if ($resolvedCourseOfferingId !== null && $resolvedCourseOfferingId !== $offering->id) {
                        $errors['class_session_id'][] = 'The selected class session does not belong to the specified course offering.';
                    }
                    $resolvedCourseOfferingId = $offering->id;
                    $resolvedAcademicTermId ??= $offering->academic_term_id;
                }
            }
        }

        // Verify course offering enrollment if specified
        if ($resolvedCourseOfferingId !== null) {
            $offering = CourseOffering::query()->find($resolvedCourseOfferingId);
            if ($offering === null) {
                $errors['course_offering_id'][] = 'The selected course offering does not exist.';
            } else {
                $resolvedAcademicTermId ??= $offering->academic_term_id;

                $isEnrolled = $student->academicGroups()
                    ->whereHas('classes', function ($q) use ($offering): void {
                        $q->where('course_offering_id', $offering->id);
                    })
                    ->exists();

                if (! $isEnrolled) {
                    $errors['course_offering_id'][] = 'Student is not enrolled in the specified course offering.';
                }
            }
        }

        // Resolve active academic term if still null
        if ($resolvedAcademicTermId === null) {
            $matchedTerm = AcademicTerm::query()
                ->whereDate('start_date', '<=', $start->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->first()
                ?? AcademicTerm::query()->orderByDesc('start_date')->first();

            $resolvedAcademicTermId = $matchedTerm?->id;
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        // Duplicate / Overlapping leave check
        $overlapQuery = LeaveRequest::query()
            ->where('student_id', $student->id)
            ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString());

        if ($resolvedCourseOfferingId !== null) {
            $overlapQuery->where(function ($q) use ($resolvedCourseOfferingId): void {
                $q->whereNull('course_offering_id')
                    ->orWhere('course_offering_id', $resolvedCourseOfferingId);
            });
        }

        $existing = $overlapQuery->first();
        if ($existing !== null) {
            $errors['start_date'][] = sprintf(
                'An overlapping %s leave request (%s: %s to %s) already exists for these dates.',
                $existing->status,
                $existing->reference_code,
                $existing->start_date?->toDateString(),
                $existing->end_date?->toDateString()
            );
            throw ValidationException::withMessages($errors);
        }

        // Quota balance check
        $quota = LeaveQuota::resolveOrCreateForStudent($student->id, $resolvedAcademicTermId);

        $poolType = 'general';
        $effectiveLimit = $quota->effectiveTotalLimit();
        $usedBefore = (int) $quota->used_days;
        $pendingBefore = (int) $quota->pending_days;

        if ($leaveType === LeaveRequest::TYPE_MEDICAL) {
            $poolType = 'medical';
            $effectiveLimit = (int) $quota->medical_limit;
            $committed = $this->sumCommittedDaysByType($student->id, $resolvedAcademicTermId, LeaveRequest::TYPE_MEDICAL);
            $usedBefore = $committed['approved'];
            $pendingBefore = $committed['pending'];
            $remainingMedical = max(0, $effectiveLimit - $committed['total']);

            if ($days > $remainingMedical) {
                $errors['leave_type'][] = sprintf(
                    'Requested medical leave (%d day(s)) exceeds remaining medical leave quota (%d day(s) available out of %d).',
                    $days,
                    $remainingMedical,
                    $effectiveLimit
                );
            }
        } elseif ($leaveType === LeaveRequest::TYPE_COMPASSIONATE) {
            $poolType = 'emergency';
            $effectiveLimit = (int) $quota->emergency_limit;
            $committed = $this->sumCommittedDaysByType($student->id, $resolvedAcademicTermId, LeaveRequest::TYPE_COMPASSIONATE);
            $usedBefore = $committed['approved'];
            $pendingBefore = $committed['pending'];
            $remainingEmergency = max(0, $effectiveLimit - $committed['total']);

            if ($days > $remainingEmergency) {
                $errors['leave_type'][] = sprintf(
                    'Requested compassionate/emergency leave (%d day(s)) exceeds remaining emergency quota (%d day(s) available out of %d).',
                    $days,
                    $remainingEmergency,
                    $effectiveLimit
                );
            }
        } else {
            $remainingGeneral = max(0, $effectiveLimit - $usedBefore - $pendingBefore);

            if ($days > $remainingGeneral) {
                $errors['quota'][] = sprintf(
                    'Insufficient leave quota: requested %d day(s), but only %d day(s) remain (Limit: %d, Used: %d, Pending: %d).',
                    $days,
                    $remainingGeneral,
                    $effectiveLimit,
                    $usedBefore,
                    $pendingBefore
                );
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        $remainingInPool = max(0, $effectiveLimit - $usedBefore - $pendingBefore);

        return [
            'calculatedDays' => $days,
            'resolvedAcademicTermId' => $resolvedAcademicTermId,
            'resolvedCourseOfferingId' => $resolvedCourseOfferingId,
            'classSessionId' => $classSessionId,
            'leaveType' => $leaveType,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'quota' => $quota,
            'metadata' => [
                'validated_days' => $days,
                'quota_snapshot' => [
                    'pool' => $poolType,
                    'effective_limit' => $effectiveLimit,
                    'used_before' => $usedBefore,
                    'pending_before' => $pendingBefore,
                    'remaining_after_submission' => max(0, $remainingInPool - $days),
                ],
            ],
        ];
    }

    /**
     * Approve a pending LeaveRequest via State Pattern, commit quota usage, sync with Module 2 Attendance,
     * and dispatch Module 5 notifications to the student, linked parents, and affected tutors.
     */
    public function approveLeaveRequest(
        LeaveRequest $leaveRequest,
        User $reviewer,
        ?string $remarks = null
    ): LeaveRequest {
        $cleanRemarks = $remarks !== null && trim($remarks) !== ''
            ? $this->sanitizer->sanitizeText($remarks, 1000)
            : 'Approved by Faculty Admin.';

        $updatedLeave = DB::transaction(function () use ($leaveRequest, $reviewer, $cleanRemarks): LeaveRequest {
            $leaveRequest = LeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();
            $transition = RequestStateContext::fromStatus($leaveRequest->status)
                ->approve($reviewer->id, $cleanRemarks);
            if ($this->usesGeneralQuotaPool($leaveRequest->leave_type)) {
                $quota = $this->lockedQuotaFor($leaveRequest);

                $days = (int) $leaveRequest->total_days;
                $newPending = max(0, (int) $quota->pending_days - $days);
                $newUsed = (int) $quota->used_days + $days;

                $quota->update([
                    'pending_days' => $newPending,
                    'used_days' => $newUsed,
                ]);
            }

            $metadata = is_array($leaveRequest->metadata) ? $leaveRequest->metadata : [];
            $metadata['state_transition'] = $transition->toArray();
            $metadata['attendance_sync'] = ['source' => 'pending', 'synced' => false, 'result' => 'pending'];

            $leaveRequest->update([
                'status' => $transition->newStatus,
                'reviewed_by_user_id' => $transition->reviewedByUserId,
                'review_remarks' => $transition->remarks,
                'reviewed_at' => $transition->transitionedAt,
                'attendance_synced_at' => null,
                'metadata' => $metadata,
            ]);

            return $leaveRequest->fresh(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);
        }, 3);

        // Module 2 must read a committed approval before it can reconcile attendance.
        $syncResult = $this->syncExcusedAttendanceWithModule2($updatedLeave);
        $metadata = is_array($updatedLeave->metadata) ? $updatedLeave->metadata : [];
        $metadata['attendance_sync'] = $syncResult;
        $updatedLeave->update([
            'attendance_synced_at' => $syncResult['synced'] ? now() : null,
            'metadata' => $metadata,
        ]);
        $updatedLeave = $updatedLeave->fresh(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);

        $this->dispatchLeaveDecisionNotifications($updatedLeave, 'approved');

        return $updatedLeave;
    }

    /**
     * Reject a pending LeaveRequest via State Pattern, release reserved pending quota days,
     * and notify the student, linked parents, and affected tutors.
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

        $updatedLeave = DB::transaction(function () use ($leaveRequest, $reviewer, $cleanRemarks): LeaveRequest {
            $leaveRequest = LeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();
            $transition = RequestStateContext::fromStatus($leaveRequest->status)
                ->reject($reviewer->id, $cleanRemarks);
            if ($this->usesGeneralQuotaPool($leaveRequest->leave_type)) {
                $quota = $this->lockedQuotaFor($leaveRequest);

                $days = (int) $leaveRequest->total_days;
                $quota->update([
                    'pending_days' => max(0, (int) $quota->pending_days - $days),
                ]);
            }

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
        }, 3);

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

        return DB::transaction(function () use ($leaveRequest, $cleanReason, $actor): LeaveRequest {
            $leaveRequest = LeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();
            $transition = RequestStateContext::fromStatus($leaveRequest->status)->cancel($cleanReason);
            if ($this->usesGeneralQuotaPool($leaveRequest->leave_type)) {
                $quota = $this->lockedQuotaFor($leaveRequest);

                $days = (int) $leaveRequest->total_days;
                $quota->update([
                    'pending_days' => max(0, (int) $quota->pending_days - $days),
                ]);
            }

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

            return $leaveRequest->fresh(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);
        }, 3);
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

        $categoryPools = $quota->categoryPoolSummary();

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
                'medical_used' => $categoryPools['medical_used_days'],
                'medical_pending' => $categoryPools['medical_pending_days'],
                'medical_remaining' => $categoryPools['medical_remaining_days'],
                'emergency_used' => $categoryPools['emergency_used_days'],
                'emergency_pending' => $categoryPools['emergency_pending_days'],
                'emergency_remaining' => $categoryPools['emergency_remaining_days'],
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
        $timetableReplacementQuery = ClassSessionRequest::query()
            ->with('classSession.timetableSlot.class')
            ->where('type', 'replacement');

        if ($filter->academicTermId !== null) {
            $leaveQuery->where('academic_term_id', $filter->academicTermId);
            $replacementQuery->whereIn('course_offering_id', $offeringIds);
            $timetableReplacementQuery->whereHas('classSession.timetableSlot.class',
                fn ($query) => $query->whereIn('course_offering_id', $offeringIds));
        }
        if ($filter->courseOfferingId !== null) {
            $leaveQuery->where('course_offering_id', $filter->courseOfferingId);
            $replacementQuery->where('course_offering_id', $filter->courseOfferingId);
            $timetableReplacementQuery->whereHas('classSession.timetableSlot.class',
                fn ($query) => $query->where('course_offering_id', $filter->courseOfferingId));
        }
        if ($filter->dateFrom !== null) {
            $leaveQuery->whereDate('start_date', '>=', $filter->dateFrom);
            $replacementQuery->whereDate('proposed_date', '>=', $filter->dateFrom);
            $timetableReplacementQuery->whereDate('starts_at', '>=', $filter->dateFrom);
        }
        if ($filter->dateTo !== null) {
            $leaveQuery->whereDate('end_date', '<=', $filter->dateTo);
            $replacementQuery->whereDate('proposed_date', '<=', $filter->dateTo);
            $timetableReplacementQuery->whereDate('starts_at', '<=', $filter->dateTo);
        }

        $allLeaves = $leaveQuery->get();
        $allReplacements = $replacementQuery->get()->concat(
            $timetableReplacementQuery->get()->map(fn (ClassSessionRequest $request) => (object) [
                'course_offering_id' => $request->classSession?->timetableSlot?->class?->course_offering_id,
                'status' => $request->status,
                'proposed_date' => $request->starts_at,
            ])
        );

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
                    fn ($r) => $r->proposed_date?->format('Y-m') === $month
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

        if (in_array($role, ['faculty_admin', 'admin'], true) && $requestedStudentId !== null) {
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
                $confirmed = ($remote['result'] ?? null) === 'reconciled'
                    && ($remote['synced'] ?? null) === true;

                return [
                    'source' => 'module2_api',
                    'synced' => $confirmed,
                    'result' => $confirmed ? 'reconciled' : 'deferred',
                    'response' => $remote,
                ];
            }

            return ['source' => 'module2_api', 'synced' => false, 'result' => 'deferred'];
        }

        return [
            'source' => 'local_event_recorded',
            'synced' => false,
            'result' => 'pending',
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

        $this->notifyAffectedTutors($leaveRequest, $student, $decision);
    }

    private function notifyAffectedTutors(LeaveRequest $leaveRequest, Student $student, string $decision): void
    {
        $tutors = Tutor::query()->with('user')
            ->whereHas('classes', function ($class) use ($leaveRequest, $student): void {
                $class->whereHas('courseOffering', fn ($offering) => $offering->where('academic_term_id', $leaveRequest->academic_term_id))
                    ->whereHas('academicGroups.students', fn ($students) => $students->whereKey($student->id)
                        ->where('student_group.academic_term_id', $leaveRequest->academic_term_id))
                    ->when($leaveRequest->course_offering_id, fn ($query, $offeringId) => $query->where('course_offering_id', $offeringId))
                    ->whereHas('timetableSlots', function ($slot) use ($leaveRequest): void {
                        $slot->whereHas('timetable', fn ($timetable) => $timetable->where('status', 'published'))
                            ->whereHas('classSessions', fn ($sessions) => $sessions->where('status', '!=', 'cancelled')
                                ->whereDate('session_date', '>=', $leaveRequest->start_date->toDateString())
                                ->whereDate('session_date', '<=', $leaveRequest->end_date->toDateString())
                                ->when($leaveRequest->class_session_id, fn ($query, $id) => $query->whereKey($id)));
                    });
            })->get();

        foreach ($tutors->pluck('user')->filter()->unique('id') as $user) {
            $this->notificationService->dispatchToUser(
                recipient: $user,
                eventType: NotificationRecord::EVENT_LEAVE_DECISION,
                subject: 'Leave Application '.ucfirst($decision).' for '.$student->name,
                message: sprintf('%s (%s) has a leave application %s from %s to %s. Reference %s.',
                    $student->name, $student->student_number, $decision,
                    $leaveRequest->start_date->toDateString(), $leaveRequest->end_date->toDateString(), $leaveRequest->reference_code),
                studentId: $student->id,
                courseOfferingId: $leaveRequest->course_offering_id,
                academicTermId: $leaveRequest->academic_term_id,
                leaveRequestId: $leaveRequest->id,
                metadata: ['reference_code' => $leaveRequest->reference_code, 'decision' => $decision, 'audience' => 'tutor'],
            );
        }
    }

    private function lockedQuotaFor(LeaveRequest $leaveRequest): LeaveQuota
    {
        $quota = LeaveQuota::resolveOrCreateForStudent(
            $leaveRequest->student_id,
            $leaveRequest->academic_term_id,
        );

        return LeaveQuota::query()->whereKey($quota->id)->lockForUpdate()->firstOrFail();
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

    private function usesGeneralQuotaPool(string $leaveType): bool
    {
        return ! in_array($leaveType, [
            LeaveRequest::TYPE_MEDICAL,
            LeaveRequest::TYPE_COMPASSIONATE,
        ], true);
    }

    /**
     * Sum approved and pending leave days for an independent category pool (medical or compassionate).
     *
     * @return array{approved: int, pending: int, total: int}
     */
    private function sumCommittedDaysByType(int $studentId, ?int $termId, string $leaveType): array
    {
        $rows = LeaveRequest::query()
            ->where('student_id', $studentId)
            ->when($termId !== null, fn ($q) => $q->where('academic_term_id', $termId))
            ->where('leave_type', $leaveType)
            ->whereIn('status', [LeaveRequest::STATUS_APPROVED, LeaveRequest::STATUS_PENDING])
            ->get(['status', 'total_days']);

        $approved = (int) $rows->where('status', LeaveRequest::STATUS_APPROVED)->sum('total_days');
        $pending = (int) $rows->where('status', LeaveRequest::STATUS_PENDING)->sum('total_days');

        return [
            'approved' => $approved,
            'pending' => $pending,
            'total' => $approved + $pending,
        ];
    }
}
