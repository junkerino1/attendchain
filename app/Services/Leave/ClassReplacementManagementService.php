<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Application service orchestrating tutor class-replacement requests,
 *              operating hours & timetable conflict validation, State Pattern approval transitions,
 *              replacement ClassSession provisioning, and Module 5 notification dispatch.
 */

namespace App\Services\Leave;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\NotificationRecord;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueUnavailability;
use App\Patterns\State\RequestStateContext;
use App\Services\Notifications\NotificationDispatchService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClassReplacementManagementService
{
    public function __construct(
        private readonly LeaveAndReplacementSanitizer $sanitizer,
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

        $requestedTutorId = isset($payload['tutor_id'])
            ? (int) $payload['tutor_id']
            : (isset($payload['teacher_id']) ? (int) $payload['teacher_id'] : null);

        $tutor = $this->resolveTargetTutor(
            $actor,
            $originalSession,
            $requestedTutorId
        );

        $proposedVenue = isset($payload['proposed_venue_id'])
            ? Venue::query()->find((int) $payload['proposed_venue_id'])
            : ($originalSession->venue ?? $originalSession->timetableSlot?->venue);

        $startTime = $this->normalizeTimeString((string) $payload['proposed_start_time']);
        $endTime = $this->normalizeTimeString((string) $payload['proposed_end_time']);
        $strictConflict = (bool) ($payload['strict_conflict_check'] ?? false);

        $validated = $this->validateReplacementRequest(
            $originalSession,
            $tutor,
            (string) $payload['proposed_date'],
            $startTime,
            $endTime,
            $proposedVenue,
            $strictConflict
        );

        $cleanReason = $this->sanitizer->sanitizeText((string) $payload['reason'], 2000);
        if (mb_strlen($cleanReason) < 3) {
            throw ValidationException::withMessages([
                'reason' => ['Please provide a valid non-empty replacement reason after sanitization.'],
            ]);
        }

        $replacement = ClassReplacementRequest::query()->create([
            'reference_code' => $this->generateReplacementReferenceCode(),
            'class_session_id' => $originalSession->id,
            'tutor_id' => $tutor->id,
            'course_offering_id' => $validated['resolvedCourseOfferingId'],
            'proposed_venue_id' => $proposedVenue?->id,
            'proposed_date' => (string) $payload['proposed_date'],
            'proposed_start_time' => $startTime,
            'proposed_end_time' => $endTime,
            'reason' => $cleanReason,
            'status' => ClassReplacementRequest::STATUS_PENDING,
            'has_venue_conflict' => $validated['hasVenueConflict'],
            'has_tutor_conflict' => $validated['hasTutorConflict'],
            'metadata' => [
                'submitted_by_user_id' => $actor->id,
                'conflicts' => $validated['conflictDetails'],
            ],
        ]);

        return $replacement->load([
            'classSession',
            'replacementSession',
            'tutor.user',
            'courseOffering.course',
            'proposedVenue',
            'reviewer',
        ]);
    }

    /**
     * Validate tutor ownership, TAR UMT Monday-Saturday 08:00-20:00 operating window,
     * venue availability/conflicts, and tutor schedule clashes.
     *
     * @return array{
     *     resolvedCourseOfferingId: int|null,
     *     hasVenueConflict: bool,
     *     hasTutorConflict: bool,
     *     conflictDetails: array<string, mixed>
     * }
     *
     * @throws ValidationException
     */
    public function validateReplacementRequest(
        ClassSession $originalSession,
        Tutor $tutor,
        string $proposedDateStr,
        string $proposedStartTime,
        string $proposedEndTime,
        ?Venue $proposedVenue,
        bool $strictConflictRejection
    ): array {
        $errors = [];
        $conflictDetails = [];
        $hasVenueConflict = false;
        $hasTutorConflict = false;

        $originalSession->loadMissing('timetableSlot.class.courseOffering');
        $teachingClass = $originalSession->timetableSlot?->class;

        if ($teachingClass === null) {
            $errors['class_session_id'][] = 'The class session is not linked to a valid teaching class.';
        } elseif ((int) $teachingClass->tutor_id !== (int) $tutor->id) {
            $errors['class_session_id'][] = 'You can only request a replacement for a class session assigned to you.';
        }

        $resolvedCourseOfferingId = $teachingClass?->course_offering_id;

        // Check for duplicate active replacement request on the same original session
        $existingActive = ClassReplacementRequest::query()
            ->where('class_session_id', $originalSession->id)
            ->whereIn('status', [ClassReplacementRequest::STATUS_PENDING, ClassReplacementRequest::STATUS_APPROVED])
            ->first();

        if ($existingActive !== null) {
            $errors['class_session_id'][] = sprintf(
                'Class session already has an active %s replacement request (%s).',
                $existingActive->status,
                $existingActive->reference_code
            );
        }

        $proposedDate = Carbon::parse($proposedDateStr);
        // TAR UMT classes run Monday (1) through Saturday (6); Sunday (0 / ISO 7) is closed
        if ($proposedDate->dayOfWeekIso === 7) {
            $errors['proposed_date'][] = 'TAR UMT replacement classes can only be scheduled Monday through Saturday (Sunday is not permitted).';
        }

        $startTime = substr($proposedStartTime, 0, 5);
        $endTime = substr($proposedEndTime, 0, 5);

        if ($endTime <= $startTime) {
            $errors['proposed_end_time'][] = 'Proposed end time must be later than proposed start time.';
        }

        // TAR UMT operating slots: 08:00 to 20:00
        if ($startTime < '08:00' || $endTime > '20:00') {
            $errors['proposed_start_time'][] = 'Replacement sessions must fall within TAR UMT operating hours (08:00 to 20:00).';
        }

        if ($endTime > $startTime && $originalSession->starts_at !== null && $originalSession->ends_at !== null) {
            $originalMinutes = (int) $originalSession->starts_at->diffInMinutes($originalSession->ends_at);
            $proposedMinutes = (int) Carbon::createFromFormat('H:i', $startTime)
                ->diffInMinutes(Carbon::createFromFormat('H:i', $endTime));

            if ($originalMinutes > 0 && $proposedMinutes !== $originalMinutes) {
                $errors['proposed_end_time'][] = sprintf(
                    'Proposed replacement duration (%d min) must match the original class session duration (%d min).',
                    $proposedMinutes,
                    $originalMinutes
                );
            }
        }

        // Venue conflicts check
        if ($proposedVenue !== null) {
            $venue = $proposedVenue;
            $startDateTime = Carbon::parse("{$proposedDateStr} {$proposedStartTime}");
            $endDateTime = Carbon::parse("{$proposedDateStr} {$proposedEndTime}");

            $venueTypeMismatch = $teachingClass !== null
                && ! empty($teachingClass->required_venue_type)
                && ! empty($venue->venue_type)
                && $venue->venue_type !== $teachingClass->required_venue_type;

            $requiredCapacity = 0;
            if ($teachingClass !== null) {
                $teachingClass->loadMissing('academicGroups.students');
                $requiredCapacity = $teachingClass->academicGroups
                    ->flatMap(fn ($group) => $group->students)
                    ->unique('id')
                    ->count();
            }
            $capacityInsufficient = $requiredCapacity > 0 && (int) $venue->capacity < $requiredCapacity;

            // 1. Check VenueUnavailability table (Module 1)
            $unavailabilityExists = VenueUnavailability::query()
                ->where('venue_id', $venue->id)
                ->where('starts_at', '<', $endDateTime)
                ->where('ends_at', '>', $startDateTime)
                ->exists();

            // 2. Check existing scheduled/replacement ClassSessions in that venue
            $sessionConflictExists = ClassSession::query()
                ->where('id', '!=', $originalSession->id)
                ->where('status', '!=', 'cancelled')
                ->whereDate('session_date', $proposedDateStr)
                ->where('starts_at', '<', $endDateTime)
                ->where('ends_at', '>', $startDateTime)
                ->where(function ($q) use ($venue): void {
                    $q->where('venue_id', $venue->id)
                        ->orWhere(function ($sub) use ($venue): void {
                            $sub->whereNull('venue_id')
                                ->whereHas('timetableSlot', function ($slotQuery) use ($venue): void {
                                    $slotQuery->where('venue_id', $venue->id);
                                });
                        });
                })
                ->whereHas('timetableSlot', function ($slotQuery): void {
                    $slotQuery->whereDoesntHave('timetable')
                        ->orWhereHas('timetable', fn ($tq) => $tq->where('status', '!=', 'archived'));
                })
                ->exists();

            // 3. Check other pending/approved ClassReplacementRequests in that venue
            $replacementConflictExists = ClassReplacementRequest::query()
                ->where('proposed_venue_id', $venue->id)
                ->whereDate('proposed_date', $proposedDateStr)
                ->whereIn('status', [ClassReplacementRequest::STATUS_PENDING, ClassReplacementRequest::STATUS_APPROVED])
                ->where('proposed_start_time', '<', $endDateTime->format('H:i:s'))
                ->where('proposed_end_time', '>', $startDateTime->format('H:i:s'))
                ->exists();

            if ($unavailabilityExists || $sessionConflictExists || $replacementConflictExists || $venueTypeMismatch || $capacityInsufficient) {
                $hasVenueConflict = true;
                $conflictDetails['venue_conflict'] = [
                    'venue_code' => $venue->code,
                    'unavailability_window' => $unavailabilityExists,
                    'scheduled_session_overlap' => $sessionConflictExists,
                    'competing_replacement_overlap' => $replacementConflictExists,
                    'venue_type_mismatch' => $venueTypeMismatch,
                    'capacity_insufficient' => $capacityInsufficient,
                ];

                if ($strictConflictRejection) {
                    $errors['proposed_venue_id'][] = "Venue {$venue->code} has a scheduling or compatibility conflict on {$proposedDateStr} between {$proposedStartTime} and {$proposedEndTime}.";
                }
            }
        }

        // Tutor schedule clashes check
        $tutor->loadMissing('user');
        $startDateTime = Carbon::parse("{$proposedDateStr} {$proposedStartTime}");
        $endDateTime = Carbon::parse("{$proposedDateStr} {$proposedEndTime}");

        // 1. Check tutor's other scheduled/replacement ClassSessions on the proposed date (excluding archived timetables)
        $sessionClashExists = ClassSession::query()
            ->where('id', '!=', $originalSession->id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('session_date', $proposedDateStr)
            ->where('starts_at', '<', $endDateTime)
            ->where('ends_at', '>', $startDateTime)
            ->whereHas('timetableSlot', function ($slotQuery) use ($tutor): void {
                $slotQuery->whereHas('class', function ($q) use ($tutor): void {
                    $q->where('tutor_id', $tutor->id);
                })->where(function ($q): void {
                    $q->whereDoesntHave('timetable')
                        ->orWhereHas('timetable', fn ($tq) => $tq->where('status', '!=', 'archived'));
                });
            })
            ->exists();

        // 2. Check tutor's other pending/approved ClassReplacementRequests on the proposed date
        $replacementClashExists = ClassReplacementRequest::query()
            ->where('tutor_id', $tutor->id)
            ->whereDate('proposed_date', $proposedDateStr)
            ->whereIn('status', [ClassReplacementRequest::STATUS_PENDING, ClassReplacementRequest::STATUS_APPROVED])
            ->where('proposed_start_time', '<', $endDateTime->format('H:i:s'))
            ->where('proposed_end_time', '>', $startDateTime->format('H:i:s'))
            ->exists();

        if ($sessionClashExists || $replacementClashExists) {
            $hasTutorConflict = true;
            $conflictDetails['tutor_conflict'] = [
                'tutor_name' => $tutor->name,
                'teacher_name' => $tutor->name,
                'scheduled_session_clash' => $sessionClashExists,
                'competing_replacement_clash' => $replacementClashExists,
            ];

            if ($strictConflictRejection) {
                $errors['proposed_start_time'][] = "Tutor {$tutor->name} already has an overlapping class or replacement request on {$proposedDateStr} between {$proposedStartTime} and {$proposedEndTime}.";
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'resolvedCourseOfferingId' => $resolvedCourseOfferingId,
            'hasVenueConflict' => $hasVenueConflict,
            'hasTutorConflict' => $hasTutorConflict,
            'conflictDetails' => $conflictDetails,
        ];
    }

    /**
     * Approve a pending ClassReplacementRequest via State Pattern, provision/link the replacement
     * ClassSession, and dispatch Module 5 notifications to the requesting tutor and enrolled students.
     */
    public function approveReplacementRequest(
        ClassReplacementRequest $replacementRequest,
        User $reviewer,
        ?string $remarks = null
    ): ClassReplacementRequest {
        $cleanRemarks = $remarks !== null && trim($remarks) !== ''
            ? $this->sanitizer->sanitizeText($remarks, 1000)
            : 'Approved by Faculty Admin.';

        $updated = DB::transaction(function () use ($replacementRequest, $reviewer, $cleanRemarks): ClassReplacementRequest {
            $replacementRequest = ClassReplacementRequest::query()->lockForUpdate()->findOrFail($replacementRequest->id);
            $transition = RequestStateContext::fromStatus($replacementRequest->status)->approve($reviewer->id, $cleanRemarks);
            $replacementRequest->loadMissing('classSession.timetableSlot');
            $originalSession = $replacementRequest->classSession;
            $replacementSessionId = $replacementRequest->replacement_session_id;

            if ($originalSession !== null && $replacementSessionId === null) {
                $proposedDateStr = $replacementRequest->proposed_date?->toDateString()
                    ?? now()->addDays(3)->toDateString();

                $startsAt = Carbon::parse("{$proposedDateStr} {$replacementRequest->proposed_start_time}");
                $endsAt = Carbon::parse("{$proposedDateStr} {$replacementRequest->proposed_end_time}");
                $resolvedVenueId = $replacementRequest->proposed_venue_id
                    ?? $originalSession->venue_id
                    ?? $originalSession->timetableSlot?->venue_id;

                $existingReplacement = ClassSession::query()
                    ->where('replacement_for_session_id', $originalSession->id)
                    ->first();

                if ($existingReplacement !== null) {
                    $existingReplacement->update([
                        'session_date' => $proposedDateStr,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'venue_id' => $resolvedVenueId,
                        'status' => 'replacement',
                    ]);
                    $replacementSessionId = $existingReplacement->id;
                } else {
                    $createdSession = ClassSession::query()->create([
                        'timetable_slot_id' => $originalSession->timetable_slot_id,
                        'session_date' => $proposedDateStr,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'venue_id' => $resolvedVenueId,
                        'replacement_for_session_id' => $originalSession->id,
                        'status' => 'replacement',
                    ]);
                    $replacementSessionId = $createdSession->id;
                }

                if ($originalSession->requires_replacement) {
                    $originalSession->forceFill(['requires_replacement' => false])->save();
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
                'tutor.user',
                'courseOffering.course',
                'proposedVenue',
                'reviewer',
            ]);
        });

        $this->dispatchReplacementDecisionNotification($updated, 'approved');

        return $updated;
    }

    /**
     * Reject a pending ClassReplacementRequest via State Pattern and notify the requesting tutor and enrolled students.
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

        $updated = DB::transaction(function () use ($replacementRequest, $reviewer, $cleanRemarks): ClassReplacementRequest {
            $replacementRequest = ClassReplacementRequest::query()->lockForUpdate()->findOrFail($replacementRequest->id);
            $transition = RequestStateContext::fromStatus($replacementRequest->status)->reject($reviewer->id, $cleanRemarks);

            $metadata = is_array($replacementRequest->metadata) ? $replacementRequest->metadata : [];
            $metadata['state_transition'] = $transition->toArray();

            $replacementRequest->update([
                'status' => $transition->newStatus,
                'reviewed_by_user_id' => $transition->reviewedByUserId,
                'review_remarks' => $transition->remarks,
                'reviewed_at' => $transition->transitionedAt,
                'metadata' => $metadata,
            ]);

            return $replacementRequest->fresh([
                'classSession',
                'replacementSession',
                'tutor.user',
                'courseOffering.course',
                'proposedVenue',
                'reviewer',
            ]);
        });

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
            'tutor.user',
            'courseOffering.course',
            'proposedVenue',
            'reviewer',
        ]);
    }

    private function resolveTargetTutor(
        User $actor,
        ClassSession $originalSession,
        ?int $requestedTutorId
    ): Tutor {
        $role = $this->userAccessGateway->resolveRole($actor);

        if (in_array($role, ['faculty_admin', 'admin'], true)) {
            if ($requestedTutorId !== null) {
                return Tutor::query()->findOrFail($requestedTutorId);
            }

            $sessionTutorId = $originalSession->timetableSlot?->class?->tutor_id;
            if ($sessionTutorId !== null) {
                return Tutor::query()->findOrFail($sessionTutorId);
            }
        }

        $ownTutor = Tutor::query()->where('user_id', $actor->id)->first();
        if ($ownTutor === null) {
            throw ValidationException::withMessages([
                'tutor_id' => ['No tutor profile is linked to the authenticated user account.'],
            ]);
        }

        if ($requestedTutorId !== null && (int) $ownTutor->id !== (int) $requestedTutorId) {
            abort(403, 'Forbidden. Tutors may only submit replacement requests for their own tutor profile.');
        }

        return $ownTutor;
    }

    private function dispatchReplacementDecisionNotification(
        ClassReplacementRequest $replacementRequest,
        string $decision
    ): void {
        $this->notificationService->notifyEnrolledStudentsOfReplacement(
            $replacementRequest->classSession,
            $decision === 'approved' ? $replacementRequest->replacementSession : null,
            $replacementRequest->reference_code,
            $replacementRequest->id,
        );

        $tutor = $replacementRequest->tutor;
        $tutor?->loadMissing('user');
        $recipientUser = $tutor?->user;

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

        if ($recipientUser !== null) {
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

        if ($decision !== 'approved') {
            return;
        }

        $replacementRequest->loadMissing('classSession.timetableSlot.class.academicGroups.students.user');
        $groups = $replacementRequest->classSession?->timetableSlot?->class?->academicGroups ?? collect();
        $students = $groups->flatMap(fn ($group) => $group->students)
            ->filter(fn ($student) => $student->user !== null)
            ->unique('user_id');

        foreach ($students as $student) {
            $this->notificationService->dispatchToUser(
                recipient: $student->user,
                eventType: NotificationRecord::EVENT_REPLACEMENT_DECISION,
                subject: "Class Replacement Approved: {$courseCode}",
                message: sprintf(
                    'Your %s class has an approved replacement on %s from %s to %s at %s.',
                    $courseCode,
                    $replacementRequest->proposed_date?->toDateString(),
                    $replacementRequest->proposed_start_time,
                    $replacementRequest->proposed_end_time,
                    $venueCode,
                ),
                channel: NotificationRecord::CHANNEL_BOTH,
                studentId: $student->id,
                courseOfferingId: $replacementRequest->course_offering_id,
                academicTermId: $replacementRequest->courseOffering?->academic_term_id,
                classReplacementRequestId: $replacementRequest->id,
                metadata: [
                    'reference_code' => $replacementRequest->reference_code,
                    'decision' => $decision,
                    'course_code' => $courseCode,
                    'proposed_date' => $replacementRequest->proposed_date?->toDateString(),
                    'venue_code' => $venueCode,
                    'audience' => 'student',
                ],
            );
        }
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
