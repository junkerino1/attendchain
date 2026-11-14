<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Application service orchestrating tutor class-replacement requests,
 *              Chain of Responsibility conflict validation, State Pattern approval transitions,
 *              replacement ClassSession provisioning, and Module 5 notification dispatch.
 */

namespace App\Services\Leave;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\NotificationRecord;
use App\Models\Teacher;
use App\Models\User;
use App\Models\Venue;
use App\Patterns\Chain\Contexts\ReplacementValidationContext;
use App\Patterns\Chain\Pipelines\ReplacementRequestValidationPipeline;
use App\Patterns\State\RequestStateContext;
use App\Services\Notifications\NotificationDispatchService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClassReplacementManagementService
{
    public function __construct(
        private readonly LeaveAndReplacementSanitizer $sanitizer,
        private readonly ReplacementRequestValidationPipeline $validationPipeline,
        private readonly NotificationDispatchService $notificationService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    /**
     * Validate and submit a tutor class-replacement request.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submitReplacementRequest(User $actor, array $payload): ClassReplacementRequest
    {
        $originalSession = ClassSession::query()
            ->with('timetableSlot.class.courseOffering')
            ->findOrFail((int) $payload['class_session_id']);

        $teacher = $this->resolveTargetTeacher(
            $actor,
            $originalSession,
            isset($payload['teacher_id']) ? (int) $payload['teacher_id'] : null
        );

        $proposedVenue = isset($payload['proposed_venue_id'])
            ? Venue::query()->find((int) $payload['proposed_venue_id'])
            : $originalSession->timetableSlot?->venue;

        $startTime = $this->normalizeTimeString((string) $payload['proposed_start_time']);
        $endTime = $this->normalizeTimeString((string) $payload['proposed_end_time']);
        $strictConflict = (bool) ($payload['strict_conflict_check'] ?? false);

        $context = new ReplacementValidationContext(
            originalSession: $originalSession,
            teacher: $teacher,
            proposedDate: (string) $payload['proposed_date'],
            proposedStartTime: $startTime,
            proposedEndTime: $endTime,
            proposedVenue: $proposedVenue,
            strictConflictRejection: $strictConflict,
        );

        $this->validationPipeline->validate($context);

        if (! $context->isValid()) {
            throw ValidationException::withMessages($context->errors());
        }

        $cleanReason = $this->sanitizer->sanitizeText((string) $payload['reason'], 2000);
        if (mb_strlen($cleanReason) < 3) {
            throw ValidationException::withMessages([
                'reason' => ['Please provide a valid non-empty replacement reason after sanitization.'],
            ]);
        }

        $replacement = ClassReplacementRequest::query()->create([
            'reference_code' => $this->generateReplacementReferenceCode(),
            'class_session_id' => $originalSession->id,
            'teacher_id' => $teacher->id,
            'course_offering_id' => $context->resolvedCourseOfferingId,
            'proposed_venue_id' => $proposedVenue?->id,
            'proposed_date' => $context->proposedDate,
            'proposed_start_time' => $startTime,
            'proposed_end_time' => $endTime,
            'reason' => $cleanReason,
            'status' => ClassReplacementRequest::STATUS_PENDING,
            'has_venue_conflict' => $context->hasVenueConflict,
            'has_tutor_conflict' => $context->hasTutorConflict,
            'metadata' => [
                'submitted_by_user_id' => $actor->id,
                'conflicts' => $context->conflictDetails(),
            ],
        ]);

        return $replacement->load([
            'classSession',
            'replacementSession',
            'teacher',
            'courseOffering.course',
            'proposedVenue',
            'reviewer',
        ]);
    }

    /**
     * Approve a pending ClassReplacementRequest via State Pattern, provision/link the replacement
     * ClassSession, and dispatch Module 5 notification to the requesting tutor.
     */
    public function approveReplacementRequest(
        ClassReplacementRequest $replacementRequest,
        User $reviewer,
        ?string $remarks = null
    ): ClassReplacementRequest {
        $cleanRemarks = $remarks !== null && trim($remarks) !== ''
            ? $this->sanitizer->sanitizeText($remarks, 1000)
            : 'Approved by Faculty Admin.';

        $stateContext = RequestStateContext::fromStatus($replacementRequest->status);
        $transition = $stateContext->approve($reviewer->id, $cleanRemarks);

        $updated = DB::transaction(function () use ($replacementRequest, $transition): ClassReplacementRequest {
            $replacementRequest->loadMissing('classSession');
            $originalSession = $replacementRequest->classSession;
            $replacementSessionId = $replacementRequest->replacement_session_id;

            if ($originalSession !== null && $replacementSessionId === null) {
                $proposedDateStr = $replacementRequest->proposed_date?->toDateString()
                    ?? now()->addDays(3)->toDateString();

                $startsAt = Carbon::parse("{$proposedDateStr} {$replacementRequest->proposed_start_time}");
                $endsAt = Carbon::parse("{$proposedDateStr} {$replacementRequest->proposed_end_time}");

                $existingOnDate = ClassSession::query()
                    ->where('timetable_slot_id', $originalSession->timetable_slot_id)
                    ->whereDate('session_date', $proposedDateStr)
                    ->first();

                if ($existingOnDate !== null) {
                    $existingOnDate->update([
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'status' => 'scheduled',
                    ]);
                    $replacementSessionId = $existingOnDate->id;
                } else {
                    $createdSession = ClassSession::query()->create([
                        'timetable_slot_id' => $originalSession->timetable_slot_id,
                        'session_date' => $proposedDateStr,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'status' => 'scheduled',
                    ]);
                    $replacementSessionId = $createdSession->id;
                }
            }

            $metadata = is_array($replacementRequest->metadata) ? $replacementRequest->metadata : [];
            $metadata['state_transition'] = $transition->toArray();

            $replacementRequest->update([
                'replacement_session_id' => $replacementSessionId,
                'status' => $transition->newStatus,
                'reviewed_by_user_id' => $transition->reviewedByUserId,
                'review_remarks' => $transition->remarks,
                'reviewed_at' => $transition->transitionedAt,
                'metadata' => $metadata,
            ]);

            return $replacementRequest->fresh([
                'classSession',
                'replacementSession',
                'teacher.user',
                'courseOffering.course',
                'proposedVenue',
                'reviewer',
            ]);
        });

        $this->dispatchReplacementDecisionNotification($updated, 'approved');

        return $updated;
    }

    /**
     * Reject a pending ClassReplacementRequest via State Pattern and notify the requesting tutor.
     */
    public function rejectReplacementRequest(
        ClassReplacementRequest $replacementRequest,
        User $reviewer,
        string $remarks
    ): ClassReplacementRequest {
        $cleanRemarks = $this->sanitizer->sanitizeText($remarks, 1000);
        if (mb_strlen($cleanRemarks) < 3) {
            throw ValidationException::withMessages([
                'review_remarks' => ['Please provide a valid rejection reason (at least 3 characters).'],
            ]);
        }

        $stateContext = RequestStateContext::fromStatus($replacementRequest->status);
        $transition = $stateContext->reject($reviewer->id, $cleanRemarks);

        $metadata = is_array($replacementRequest->metadata) ? $replacementRequest->metadata : [];
        $metadata['state_transition'] = $transition->toArray();

        $replacementRequest->update([
            'status' => $transition->newStatus,
            'reviewed_by_user_id' => $transition->reviewedByUserId,
            'review_remarks' => $transition->remarks,
            'reviewed_at' => $transition->transitionedAt,
            'metadata' => $metadata,
        ]);

        $updated = $replacementRequest->fresh([
            'classSession',
            'replacementSession',
            'teacher.user',
            'courseOffering.course',
            'proposedVenue',
            'reviewer',
        ]);

        $this->dispatchReplacementDecisionNotification($updated, 'rejected');

        return $updated;
    }

    /**
     * Cancel a pending ClassReplacementRequest via State Pattern.
     */
    public function cancelReplacementRequest(
        ClassReplacementRequest $replacementRequest,
        User $actor,
        ?string $reason = null
    ): ClassReplacementRequest {
        $cleanReason = $reason !== null && trim($reason) !== ''
            ? $this->sanitizer->sanitizeText($reason, 1000)
            : 'Cancelled by requesting tutor.';

        $stateContext = RequestStateContext::fromStatus($replacementRequest->status);
        $transition = $stateContext->cancel($cleanReason);

        $metadata = is_array($replacementRequest->metadata) ? $replacementRequest->metadata : [];
        $metadata['state_transition'] = array_merge($transition->toArray(), [
            'cancelled_by_user_id' => $actor->id,
        ]);

        $replacementRequest->update([
            'status' => $transition->newStatus,
            'review_remarks' => $transition->remarks,
            'cancelled_at' => $transition->transitionedAt,
            'metadata' => $metadata,
        ]);

        return $replacementRequest->fresh([
            'classSession',
            'replacementSession',
            'teacher',
            'courseOffering.course',
            'proposedVenue',
            'reviewer',
        ]);
    }

    private function resolveTargetTeacher(
        User $actor,
        ClassSession $originalSession,
        ?int $requestedTeacherId
    ): Teacher {
        $role = $this->userAccessGateway->resolveRole($actor);

        if ($role === 'faculty_admin') {
            if ($requestedTeacherId !== null) {
                return Teacher::query()->findOrFail($requestedTeacherId);
            }

            $sessionTeacherId = $originalSession->timetableSlot?->class?->teacher_id;
            if ($sessionTeacherId !== null) {
                return Teacher::query()->findOrFail($sessionTeacherId);
            }
        }

        $ownTeacher = Teacher::query()->where('user_id', $actor->id)->first();
        if ($ownTeacher === null) {
            throw ValidationException::withMessages([
                'teacher_id' => ['No tutor/teacher profile is linked to the authenticated user account.'],
            ]);
        }

        if ($requestedTeacherId !== null && (int) $ownTeacher->id !== (int) $requestedTeacherId) {
            abort(403, 'Forbidden. Tutors may only submit replacement requests for their own teacher profile.');
        }

        return $ownTeacher;
    }

    private function dispatchReplacementDecisionNotification(
        ClassReplacementRequest $replacementRequest,
        string $decision
    ): void {
        $teacher = $replacementRequest->teacher;
        $teacher?->loadMissing('user');
        $recipientUser = $teacher?->user;

        if ($recipientUser === null) {
            return;
        }

        $courseCode = $replacementRequest->courseOffering?->course?->code
            ?? $replacementRequest->courseOffering?->offering_code
            ?? 'Course';
        $venueCode = $replacementRequest->proposedVenue?->code ?? 'TBA';
        $decisionTitle = ucfirst($decision);

        $subject = "Class Replacement {$decisionTitle}: {$replacementRequest->reference_code} ({$courseCode})";
        $message = sprintf(
            "Your class replacement request %s for %s on %s (%s - %s at %s) has been %s. Remarks: %s",
            $replacementRequest->reference_code,
            $courseCode,
            $replacementRequest->proposed_date?->toDateString(),
            $replacementRequest->proposed_start_time,
            $replacementRequest->proposed_end_time,
            $venueCode,
            strtoupper($decision),
            (string) ($replacementRequest->review_remarks ?? 'N/A')
        );

        $this->notificationService->dispatchToUser(
            recipient: $recipientUser,
            eventType: NotificationRecord::EVENT_REPLACEMENT_DECISION,
            subject: $subject,
            message: $message,
            channel: NotificationRecord::CHANNEL_BOTH,
            courseOfferingId: $replacementRequest->course_offering_id,
            academicTermId: $replacementRequest->courseOffering?->academic_term_id,
            classReplacementRequestId: $replacementRequest->id,
            metadata: [
                'reference_code' => $replacementRequest->reference_code,
                'decision' => $decision,
                'course_code' => $courseCode,
                'proposed_date' => $replacementRequest->proposed_date?->toDateString(),
                'venue_code' => $venueCode,
            ],
        );
    }

    private function normalizeTimeString(string $value): string
    {
        return strlen($value) === 5 ? "{$value}:00" : $value;
    }

    private function generateReplacementReferenceCode(): string
    {
        $prefix = 'CR-'.now()->format('Ym').'-';
        $nextSeq = ClassReplacementRequest::query()->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $exists = ClassReplacementRequest::query()->where('reference_code', $candidate)->exists();
            $nextSeq++;
        } while ($exists);

        return $candidate;
    }
}
