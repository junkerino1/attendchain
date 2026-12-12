<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AcademicHoliday;
use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\ClassSessionRequest;
use App\Models\NotificationRecord;
use App\Models\User;
use App\Models\Venue;
use App\Services\Notifications\NotificationDispatchService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ClassReplacementService
{
    public const SESSION_RELATIONS = [
        'timetableSlot.timetable.academicTerm', 'timetableSlot.class.courseOffering.academicLevels',
        'timetableSlot.class.academicGroups.students', 'timetableSlot.class.tutor.tutorAvailabilities',
        'timetableSlot.class.tutor.user', 'timetableSlot.class.courseOffering.course',
    ];

    public function __construct(
        private readonly ReplacementConflictService $conflicts,
        private readonly NotificationDispatchService $notifications,
    ) {}

    /** Serialize dated schedule writes across terms so two approvals cannot double-book resources. */
    public function lockCalendar(): void
    {
        DB::table('session_schedule_locks')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    public function session(int $id, User $user, bool $tutorOnly = false): ClassSession
    {
        $session = ClassSession::with(self::SESSION_RELATIONS)->findOrFail($id);
        $admin = $user->role === UserRole::Admin;
        $owns = $user->role === UserRole::Tutor && $user->tutor?->id === $session->timetableSlot->class->tutor_id;
        abort_unless($owns || ($admin && ! $tutorOnly), 403, 'You may only manage your own teaching sessions.');
        abort_unless($session->timetableSlot->timetable->status === 'published', 409, 'Only active timetable sessions can be managed.');

        return $session;
    }

    public function requireReplacement(ClassSession $session): void
    {
        abort_unless($session->status === 'cancelled' && $session->requires_replacement
            && ! ClassSession::where('replacement_for_session_id', $session->id)->exists(),
            409, 'This class does not require a replacement or already has one.');
    }

    /** Cancel only this dated lesson; its recurring slot and other weeks remain intact. */
    private function cancel(ClassSession $session, string $reason, int $actor): void
    {
        $session->forceFill([
            'status' => 'cancelled', 'requires_replacement' => true,
            'cancellation_reason' => $reason, 'cancelled_by' => $actor, 'cancelled_at' => now(),
        ])->save();
    }

    public function holidays(string $termCode, array $dates, string $reason, User $admin): array
    {
        return DB::transaction(function () use ($termCode, $dates, $reason, $admin): array {
            $this->lockCalendar();
            $term = AcademicTerm::where('code', $termCode)->firstOrFail();
            $count = 0;
            foreach ($dates as $day) {
                abort_if($day < $term->start_date->toDateString() || $day > $term->end_date->toDateString()
                    || $day < today()->toDateString(), 422, 'Holiday dates must be within the term and cannot be in the past.');
                if (! AcademicHoliday::where('academic_term_id', $term->id)->whereDate('date', $day)->exists()) {
                    AcademicHoliday::create(['academic_term_id' => $term->id, 'date' => $day,
                        'reason' => $reason, 'created_by' => $admin->id]);
                }
                $sessions = ClassSession::whereHas('timetableSlot.timetable', fn ($q) =>
                    $q->where('academic_term_id', $term->id)->where('status', 'published'))
                    ->whereDate('starts_at', $day)->whereIn('status', ['scheduled', 'replacement'])->get();
                abort_if($sessions->contains(fn ($session) => $session->starts_at->lte(now())), 409, 'This holiday would alter a lesson that has already started.');
                foreach ($sessions as $session) {
                    $this->cancel($session, $reason, $admin->id);
                    // The holiday has already cancelled the lesson, so pending requests are obsolete.
                    ClassSessionRequest::where('class_session_id', $session->id)->where('status', 'pending')->update([
                        'status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(),
                        'review_reason' => 'Session cancelled because of a declared holiday.',
                    ]);
                    $count++;
                }
            }

            return ['dates' => $dates, 'cancelled_sessions' => $count];
        });
    }

    /** A request reserves no resources; approval performs the final conflict check. */
    public function request(int $sessionId, User $user, string $reason, ?string $startsAt = null, ?string $venueCode = null): ClassSessionRequest
    {
        return DB::transaction(function () use ($sessionId, $user, $reason, $startsAt, $venueCode): ClassSessionRequest {
            $this->lockCalendar();
            $session = $this->session($sessionId, $user, $startsAt === null);
            abort_if(ClassSessionRequest::where('class_session_id', $session->id)->where('status', 'pending')->exists(),
                409, 'This session already has a pending request.');
            $values = ['class_session_id' => $session->id, 'requested_by' => $user->id, 'reason' => $reason];
            if ($startsAt === null) {
                abort_unless(in_array($session->status, ['scheduled', 'replacement'], true) && $session->starts_at->gt(now()),
                    409, 'Only a future scheduled or replacement lesson can be cancelled.');
                $values['type'] = 'cancellation';
            } else {
                $this->requireReplacement($session);
                $start = CarbonImmutable::parse($startsAt);
                $venue = Venue::where('code', $venueCode)->firstOrFail();
                $issue = $this->conflicts->issue($session, $venue, $start, $this->conflicts->bookings($start));
                abort_if($issue !== null, 409, $issue ?? '');
                $values += ['type' => 'replacement', 'venue_id' => $venue->id,
                    'starts_at' => $start, 'ends_at' => $start->addMinutes($session->timetableSlot->class->duration_minutes)];
            }

            return ClassSessionRequest::create($values)->refresh();
        });
    }

    public function decide(int $id, string $decision, ?string $reason, User $admin): ClassSessionRequest
    {
        return DB::transaction(function () use ($id, $decision, $reason, $admin): ClassSessionRequest {
            $this->lockCalendar();
            $request = ClassSessionRequest::findOrFail($id);
            if ($request->status === $decision) return $request; // Safe retry of the same decision.
            abort_unless($request->status === 'pending', 409, 'This request has already been reviewed.');
            if ($decision === 'approved') {
                $session = $this->session($request->class_session_id, $admin);
                if ($request->type === 'cancellation') {
                    abort_unless(in_array($session->status, ['scheduled', 'replacement'], true) && $session->starts_at->gt(now()),
                        409, 'Only a future scheduled or replacement lesson can be cancelled.');
                    $this->cancel($session, $request->reason, $admin->id);
                } else {
                    $this->requireReplacement($session);
                    $start = CarbonImmutable::parse($request->starts_at);
                    $venue = Venue::findOrFail($request->venue_id);
                    $issue = $this->conflicts->issue($session, $venue, $start, $this->conflicts->bookings($start));
                    abort_if($issue !== null, 409, $issue ?? '');
                    $replacement = ClassSession::create([
                        'timetable_slot_id' => $session->timetable_slot_id,
                        'session_date' => $start->toDateString(),
                        'starts_at' => $start, 'ends_at' => $start->addMinutes($session->timetableSlot->class->duration_minutes),
                        'venue_id' => $venue->id, 'status' => 'replacement',
                        'replacement_for_session_id' => $session->id,
                    ]);
                    $session->forceFill(['requires_replacement' => false])->save();
                    $request->result_session_id = $replacement->id;
                }
            }
            $request->forceFill(['status' => $decision, 'reviewed_by' => $admin->id,
                'reviewed_at' => now(), 'review_reason' => $reason])->save();

            if ($request->type === 'replacement') {
                DB::afterCommit(function () use ($request): void {
                    $reference = 'Timetable request #'.$request->id;
                    $this->notifications->notifyEnrolledStudentsOfReplacement(
                        $request->classSession,
                        ClassSession::find($request->result_session_id),
                        $reference,
                    );

                    $recipient = User::find($request->requested_by);
                    if ($recipient !== null) {
                        $this->notifications->dispatchToUser(
                            recipient: $recipient,
                            eventType: NotificationRecord::EVENT_REPLACEMENT_DECISION,
                            subject: 'Class Replacement '.ucfirst($request->status),
                            message: "{$reference} was {$request->status}. Check your timetable for the current schedule.",
                            metadata: ['reference_code' => $reference, 'decision' => $request->status, 'audience' => 'tutor'],
                        );
                    }
                });
            }

            return $request;
        });
    }

    public function candidates(ClassSession $session, string $from, string $to): array
    {
        $this->requireReplacement($session);
        $day = CarbonImmutable::parse($from)->startOfDay();
        $last = CarbonImmutable::parse($to)->startOfDay();
        $class = $session->timetableSlot->class;
        $venues = Venue::orderBy('code')->get()->filter(fn ($venue) =>
            $venue->venue_type === $class->required_venue_type && $venue->access_type === 'all');
        $candidates = [];
        for (; $day->lte($last); $day = $day->addDay()) {
            $bookings = $this->conflicts->bookings($day);
            for ($minute = config('timetable.start_minute'); $minute + $class->duration_minutes <= config('timetable.end_minute'); $minute += config('timetable.interval_minutes')) {
                $start = $day->addMinutes($minute);
                foreach ($venues as $venue) {
                    if ($this->conflicts->issue($session, $venue, $start, $bookings) !== null) continue;
                    $candidates[] = ['starts_at' => $start->format('Y-m-d H:i:s'),
                        'ends_at' => $start->addMinutes($class->duration_minutes)->format('Y-m-d H:i:s'),
                        'venue_code' => $venue->code];
                    if (count($candidates) === 100) {
                        return ['candidates' => $candidates, 'limit_reached' => true];
                    }
                }
            }
        }

        return ['candidates' => $candidates, 'limit_reached' => false];
    }
}
