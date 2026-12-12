<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Application service orchestrating notification dispatch through the Observer Pattern
 *              (persistence, AWS SES email delivery, and low-attendance cooldown deduplication).
 */

namespace App\Services\Notifications;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Events\AcademicEvent;
use App\Mail\AttendChainAlertMail;
use App\Models\AcademicTerm;
use App\Models\AnalyticsAlertPolicy;
use App\Models\CourseOffering;
use App\Models\ClassSession;
use App\Models\LowAttendanceAlertLog;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\User;
use App\Observers\AcademicEventSubject;
use App\Observers\AwsSesEmailObserver;
use App\Observers\LowAttendanceCooldownObserver;
use App\Observers\NotificationPersistenceObserver;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NotificationDispatchService
{
    public function __construct(
        private readonly NotificationSanitizer $sanitizer,
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    /**
     * Dispatch a notification using the Observer Pattern subject + observers.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function dispatchToUser(
        User $recipient,
        string $eventType,
        string $subject,
        string $message,
        string $channel = NotificationRecord::CHANNEL_BOTH,
        ?int $studentId = null,
        ?int $courseOfferingId = null,
        ?int $academicTermId = null,
        ?int $leaveRequestId = null,
        ?int $classReplacementRequestId = null,
        array $metadata = []
    ): NotificationRecord {
        $subjectInstance = new AcademicEventSubject();
        $subjectInstance->attach(new NotificationPersistenceObserver($this->sanitizer));
        $subjectInstance->attach(new AwsSesEmailObserver());
        $subjectInstance->attach(new LowAttendanceCooldownObserver());

        $event = new AcademicEvent(
            eventType: $eventType,
            recipientUserId: $recipient->id,
            recipientEmail: $recipient->email,
            recipientName: $recipient->name,
            subject: $subject,
            message: $message,
            channel: $channel,
            studentId: $studentId,
            courseOfferingId: $courseOfferingId,
            academicTermId: $academicTermId,
            leaveRequestId: $leaveRequestId,
            classReplacementRequestId: $classReplacementRequestId,
            metadata: $metadata,
        );

        $subjectInstance->notify($event);

        return $event->notificationRecord->fresh();
    }

    public function notifyEnrolledStudentsOfReplacement(
        ClassSession $originalSession,
        ?ClassSession $replacementSession,
        string $reference,
        ?int $classReplacementRequestId = null,
    ): void {
        $class = $originalSession->timetableSlot->class;
        $offering = $class->courseOffering;
        $courseCode = $offering->course->code;
        $decision = $replacementSession === null ? 'rejected' : 'approved';
        $subject = 'Class Replacement '.ucfirst($decision)." for {$courseCode}";
        $message = $replacementSession === null
            ? "Replacement request {$reference} for {$courseCode} was rejected. Check your timetable for the current schedule."
            : sprintf('Replacement for %s (%s) is scheduled for %s to %s at %s. Reference %s.',
                $courseCode, $class->class_code, $replacementSession->starts_at->format('d M Y H:i'),
                $replacementSession->ends_at->format('H:i'), $replacementSession->venue?->code ?? 'TBA', $reference);

        $students = Student::query()->with('user')->whereNotNull('user_id')
            ->whereHas('academicGroups', fn ($group) => $group
                ->where('student_group.academic_term_id', $offering->academic_term_id)
                ->whereHas('classes', fn ($classes) => $classes->whereKey($class->id)))
            ->get()->unique('user_id');

        foreach ($students as $student) {
            $this->dispatchToUser(
                recipient: $student->user,
                eventType: NotificationRecord::EVENT_REPLACEMENT_DECISION,
                subject: $subject,
                message: $message,
                studentId: $student->id,
                courseOfferingId: $offering->id,
                academicTermId: $offering->academic_term_id,
                classReplacementRequestId: $classReplacementRequestId,
                metadata: ['reference_code' => $reference, 'decision' => $decision, 'audience' => 'student'],
            );
        }
    }

    /**
     * Dispatch low-attendance warning to the student (if linked to a user) and all linked parents,
     * respecting AnalyticsAlertPolicy cooldown rules unless forced by an administrator.
     *
     * @return array{dispatched: array<int, NotificationRecord>, skipped_cooldown: bool}
     */
    public function dispatchLowAttendanceAlert(
        Student $student,
        CourseOffering $courseOffering,
        float $attendancePercentage,
        int $lateCount,
        int $absentCount,
        bool $force = false
    ): array {
        $student->loadMissing('user');
        $courseOffering->loadMissing('course', 'academicTerm');

        $termId = (int) $courseOffering->academic_term_id;
        $policy = AnalyticsAlertPolicy::resolveEffectivePolicy($termId);
        $cooldownDays = (int) $policy['alert_cooldown_days'];

        if (! $force) {
            $recentLogExists = LowAttendanceAlertLog::query()
                ->withinCooldown($student->id, $courseOffering->id, $termId, $cooldownDays)
                ->exists();

            if ($recentLogExists) {
                return [
                    'dispatched' => [],
                    'skipped_cooldown' => true,
                ];
            }
        }

        $courseCode = $courseOffering->course?->code ?? $courseOffering->offering_code;
        $courseName = $courseOffering->course?->name ?? 'Course';
        $termCode = $courseOffering->academicTerm?->code ?? '';

        $belowThreshold = $attendancePercentage < (float) $policy['min_attendance_percentage'];
        $subject = ($belowThreshold ? 'Low Attendance Warning' : 'Late Arrival Warning').": {$student->student_number} ({$courseCode})";
        $message = sprintf(
            "Student %s (%s) currently has %.2f%% attendance in %s - %s (%s). Attendance %s the %.2f%% threshold (Late: %d, Absent: %d). Please review the attendance record.",
            $student->name,
            $student->student_number,
            $attendancePercentage,
            $courseCode,
            $courseName,
            $termCode,
            $belowThreshold ? 'is below' : 'meets',
            (float) $policy['min_attendance_percentage'],
            $lateCount,
            $absentCount
        );

        $metadata = [
            'student_number' => $student->student_number,
            'course_code' => $courseCode,
            'term_code' => $termCode,
            'attendance_percentage' => round($attendancePercentage, 2),
            'threshold_percentage' => (float) $policy['min_attendance_percentage'],
            'late_count' => $lateCount,
            'absent_count' => $absentCount,
        ];

        $dispatched = [];

        if ($student->user !== null) {
            $dispatched[] = $this->dispatchToUser(
                recipient: $student->user,
                eventType: NotificationRecord::EVENT_LOW_ATTENDANCE,
                subject: $subject,
                message: $message,
                channel: NotificationRecord::CHANNEL_BOTH,
                studentId: $student->id,
                courseOfferingId: $courseOffering->id,
                academicTermId: $termId,
                metadata: $metadata,
            );
        }

        $linkedParents = $this->userAccessGateway->getLinkedParentsForStudent($student);
        foreach ($linkedParents as $parentUser) {
            $dispatched[] = $this->dispatchToUser(
                recipient: $parentUser,
                eventType: NotificationRecord::EVENT_LOW_ATTENDANCE,
                subject: $subject,
                message: $message,
                channel: NotificationRecord::CHANNEL_BOTH,
                studentId: $student->id,
                courseOfferingId: $courseOffering->id,
                academicTermId: null, // Cooldown log is already captured once per student/course/term above if student user exists; handled below if no student user.
                metadata: array_merge($metadata, ['audience' => 'parent']),
            );
        }

        // Record cooldown when only a parent delivery succeeds; the observer records successful student delivery.
        $delivered = collect($dispatched)->first(fn (NotificationRecord $record) => $record->status !== NotificationRecord::STATUS_FAILED);
        if (($student->user === null || ($dispatched[0]->status ?? null) === NotificationRecord::STATUS_FAILED) && $delivered !== null) {
            LowAttendanceAlertLog::query()->create([
                'student_id' => $student->id,
                'course_offering_id' => $courseOffering->id,
                'academic_term_id' => $termId,
                'notification_id' => $delivered->id,
                'attendance_percentage' => $attendancePercentage,
                'late_count' => $lateCount,
                'absent_count' => $absentCount,
                'triggered_at' => now(),
            ]);
        }

        return [
            'dispatched' => $dispatched,
            'skipped_cooldown' => false,
        ];
    }

    public function dispatchLoginAlert(User $user, string $ipAddress, ?string $userAgent = null): NotificationRecord
    {
        $subject = 'New AttendChain Login Detected';
        $message = sprintf(
            'Your AttendChain account (%s) signed in on %s from IP %s.',
            $user->email,
            now()->toDateTimeString(),
            $ipAddress
        );

        return $this->dispatchToUser(
            recipient: $user,
            eventType: NotificationRecord::EVENT_LOGIN_ALERT,
            subject: $subject,
            message: $message,
            channel: NotificationRecord::CHANNEL_BOTH,
            metadata: [
                'ip_address' => $ipAddress,
                'user_agent' => mb_substr((string) ($userAgent ?? 'Unknown'), 0, 200),
                'login_at' => now()->toIso8601String(),
            ],
        );
    }

    /**
     * Dispatch an enrolment alert to the student (if linked to a user) and all linked parents.
     *
     * @return array<int, NotificationRecord>
     */
    public function dispatchEnrollmentAlert(
        Student $student,
        ?CourseOffering $courseOffering = null,
        ?string $groupLabel = null,
        ?int $academicTermId = null
    ): array {
        $student->loadMissing('user');
        $courseOffering?->loadMissing('course', 'academicTerm');

        $resolvedTermId = $academicTermId ?? $courseOffering?->academic_term_id;
        $courseCode = $courseOffering?->course?->code ?? $courseOffering?->offering_code;
        $courseName = $courseOffering?->course?->name;
        $termCode = $courseOffering?->academicTerm?->code
            ?? ($resolvedTermId !== null ? AcademicTerm::query()->whereKey($resolvedTermId)->value('code') : null);

        $targetLabel = $courseCode
            ? ($courseName ? "{$courseCode} - {$courseName}" : $courseCode)
            : ($groupLabel ?: 'Academic Cohort');

        $groupSuffix = ($groupLabel !== null && $groupLabel !== '' && $groupLabel !== $targetLabel)
            ? " [Group: {$groupLabel}]"
            : '';

        $subject = "Enrolment Confirmed: {$student->student_number} ({$targetLabel})";
        $message = sprintf(
            'Student %s (%s) has been enrolled in %s%s%s.',
            $student->name,
            $student->student_number,
            $targetLabel,
            $groupSuffix,
            $termCode ? " for term {$termCode}" : ''
        );

        $metadata = array_filter([
            'student_number' => $student->student_number,
            'course_code' => $courseCode,
            'group_label' => $groupLabel,
            'term_code' => $termCode,
        ], static fn ($value) => $value !== null && $value !== '');

        $dispatched = [];

        if ($student->user !== null) {
            $dispatched[] = $this->dispatchToUser(
                recipient: $student->user,
                eventType: NotificationRecord::EVENT_ENROLLMENT,
                subject: $subject,
                message: $message,
                channel: NotificationRecord::CHANNEL_BOTH,
                studentId: $student->id,
                courseOfferingId: $courseOffering?->id,
                academicTermId: $resolvedTermId,
                metadata: $metadata,
            );
        }

        $linkedParents = $this->userAccessGateway->getLinkedParentsForStudent($student);
        foreach ($linkedParents as $parentUser) {
            $dispatched[] = $this->dispatchToUser(
                recipient: $parentUser,
                eventType: NotificationRecord::EVENT_ENROLLMENT,
                subject: $subject,
                message: $message,
                channel: NotificationRecord::CHANNEL_BOTH,
                studentId: $student->id,
                courseOfferingId: $courseOffering?->id,
                academicTermId: $resolvedTermId,
                metadata: array_merge($metadata, ['audience' => 'parent']),
            );
        }

        return $dispatched;
    }

    public function retryNotification(NotificationRecord $record): NotificationRecord
    {
        if ($record->channel === NotificationRecord::CHANNEL_IN_APP) {
            return $record;
        }

        $record->loadMissing('recipient');
        $recipientName = $record->recipient?->name ?? $record->recipient_email;
        $mailerName = (string) config('attendchain.mail.mailer', config('mail.default', 'log'));

        try {
            $sentMessage = Mail::mailer($mailerName)
                ->to($record->recipient_email)
                ->send(new AttendChainAlertMail(
                    alertSubject: $record->subject,
                    recipientName: $recipientName,
                    eventType: $record->event_type,
                    alertMessage: $record->message,
                    metadata: is_array($record->metadata) ? $record->metadata : [],
                ));

            $messageId = null;
            if ($sentMessage !== null && method_exists($sentMessage, 'getMessageId')) {
                $messageId = $sentMessage->getMessageId();
            }

            $record->update([
                'status' => NotificationRecord::STATUS_SENT,
                'ses_message_id' => $messageId ?: 'retry-'.uniqid(),
                'error_message' => null,
                'sent_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Retry AWS SES notification failed', [
                'notification_id' => $record->id,
                'error' => $exception->getMessage(),
            ]);

            $record->update([
                'status' => NotificationRecord::STATUS_FAILED,
                'error_message' => mb_substr($exception->getMessage(), 0, 1000),
            ]);
        }

        return $record->fresh();
    }
}
