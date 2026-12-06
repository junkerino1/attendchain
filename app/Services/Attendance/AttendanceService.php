<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Enums\AttendanceWindowState;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\User;
use App\Policies\AttendanceWindowPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AttendanceService
{
    public function __construct(
        private readonly AttendanceEligibilityService $eligibility,
        private readonly AcademicSessionTimeResolver $times,
        private readonly AttendanceWindowPolicy $policy,
    ) {}

    public function sessions(User $actor, array $filters): Builder
    {
        $query = ClassSession::query()->select('class_sessions.*')
            ->join('timetable_slots as m2_slot', 'm2_slot.id', '=', 'class_sessions.timetable_slot_id')
            ->join('timetables as m2_timetable', 'm2_timetable.id', '=', 'm2_slot.timetable_id')
            ->join('classes as m2_class', 'm2_class.id', '=', 'm2_slot.class_id')
            ->join('course_offerings as m2_offering', 'm2_offering.id', '=', 'm2_class.course_offering_id')
            ->where('m2_timetable.status', 'published')
            ->whereColumn('m2_offering.academic_term_id', 'm2_timetable.academic_term_id')
            ->with(AttendanceEligibilityService::RELATIONS);
        $role = $actor->getRawOriginal('role');
        if ($role === 'tutor') {
            $query->where(function ($q) use ($actor): void {
                $q->where('m2_class.tutor_id', $actor->tutor?->id ?? 0)
                    ->orWhereIn('class_sessions.id', AttendanceWindow::select('class_session_id')
                        ->where('assigned_tutor_user_id', $actor->id));
            });
        } elseif ($role === 'student') {
            $studentId = $actor->student?->id ?? 0;
            $query->where(function ($q) use ($studentId): void {
                $q->whereIn('class_sessions.id', AttendanceRecord::select('class_session_id')->where('student_id', $studentId))
                    ->orWhere(function ($unopened) use ($studentId): void {
                        $unopened->whereNotIn('class_sessions.id', AttendanceWindow::select('class_session_id')->whereNotNull('roster_frozen_at'))
                            ->whereHas('timetableSlot.class.academicGroups', function ($groups) use ($studentId): void {
                                $groups->whereColumn('academic_groups.academic_term_id', 'm2_timetable.academic_term_id')
                                    ->whereHas('students', fn ($students) => $students->whereKey($studentId)
                                        ->whereColumn('student_group.academic_term_id', 'academic_groups.academic_term_id'));
                            });
                    });
            });
        } elseif ($role === 'admin' && $actor->admin?->faculty_id !== null) {
            $query->whereHas('timetableSlot.class.courseOffering.course', fn ($q) => $q->where('faculty_id', $actor->admin->faculty_id));
        } else {
            abort(403, 'Attendance access requires a supported role and faculty assignment.');
        }
        if (isset($filters['academic_term_id'])) {
            $query->where('m2_timetable.academic_term_id', $filters['academic_term_id']);
        }
        if (isset($filters['course_offering_id'])) {
            $query->where('m2_class.course_offering_id', $filters['course_offering_id']);
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            if (isset($filters[$key])) {
                $query->whereDate('class_sessions.session_date', $operator, $filters[$key]);
            }
        }

        return $query->orderBy('class_sessions.starts_at')->orderBy('class_sessions.id');
    }

    public function window(ClassSession $session): ?AttendanceWindow
    {
        return AttendanceWindow::where('class_session_id', $session->id)->first();
    }

    /** Foundation only: public opening remains disabled until Phase 2 supplies the full lifecycle. */
    public function open(User $actor, ClassSession $session): AttendanceWindow
    {
        abort_unless($this->policy->open($actor, $session), 403, 'Only the assigned tutor may open attendance.');
        abort_unless(config('attendance.opening_enabled') === true, 503,
            'Attendance opening is not enabled until the Phase 2 check-in and closure workflow is complete.');

        return DB::transaction(function () use ($actor, $session): AttendanceWindow {
            // Lock the existing parent even before an attendance window exists: serializes first-open requests.
            $current = ClassSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $current->load(AttendanceEligibilityService::RELATIONS);
            abort_unless($this->policy->open($actor, $current), 403, 'Tutor assignment changed.');
            $this->eligibility->assertAcademicSession($current);
            abort_if(AttendanceWindow::where('class_session_id', $current->id)->exists(), 409,
                'Attendance already has a window; the original opening and roster are preserved.');
            $schedule = $this->times->resolve($current);
            $now = CarbonImmutable::now('UTC');
            $this->times->assertOpeningAllowed($schedule, $now);
            $roster = $this->eligibility->roster($current);
            abort_if($roster->isEmpty(), 409, 'Attendance cannot open with an empty eligible roster.');
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $window = new AttendanceWindow;
            $window->forceFill([
                'class_session_id' => $current->id, 'state' => AttendanceWindowState::Open,
                'assigned_tutor_id' => $current->timetableSlot->class->tutor_id,
                'assigned_tutor_user_id' => $current->timetableSlot->class->tutor->user_id,
                'scheduled_starts_at' => $schedule['starts_at'], 'scheduled_ends_at' => $schedule['ends_at'],
                'schedule_timezone' => $schedule['schedule_timezone'], 'schedule_semantics' => $schedule['schedule_semantics'],
                'correction_deadline_at' => $schedule['correction_deadline_at'],
                'first_opened_at' => $now, 'opened_by_user_id' => $actor->id,
                'late_deadline_at' => $this->times->lateDeadline($schedule, $now),
                'roster_frozen_at' => $now, 'pin_hash' => Hash::make($pin),
                'pin_ciphertext' => $pin, 'pin_version' => 1, 'credential_version' => 1,
            ])->save();
            foreach ($roster as $membership) {
                $group = $membership->academicGroup;
                $record = new AttendanceRecord;
                $record->forceFill([
                    'attendance_window_id' => $window->id, 'class_session_id' => $current->id,
                    'student_id' => $membership->student_id, 'student_group_id' => $membership->id,
                    'academic_group_id' => $group->id, 'faculty_id' => $group->cohort->programme->faculty_id,
                    'academic_snapshot' => [
                        'academic_term_id' => $membership->academic_term_id,
                        'academic_group_id' => $group->id, 'group_number' => $group->group_number,
                        'programme_id' => $group->cohort->programme_id,
                        'faculty_id' => $group->cohort->programme->faculty_id,
                        'course_faculty_id' => $current->timetableSlot->class->courseOffering->course->faculty_id,
                        'course_offering_id' => $current->timetableSlot->class->course_offering_id,
                        'class_id' => $current->timetableSlot->class_id,
                    ],
                    'outcome' => null, 'verification_status' => 'pending',
                ])->save();
            }
            // Deliberate allowlist: credential and student personal data never enter the event.
            $change = new AttendanceRecordChange;
            $change->forceFill([
                'event_id' => (string) Str::uuid(), 'operation_id' => (string) Str::uuid(),
                'attendance_window_id' => $window->id, 'event_type' => 'attendance.opened',
                'actor_user_id' => $actor->id, 'actor_type' => 'human', 'before_values' => null,
                'after_values' => [
                    'state' => 'open', 'class_session_id' => $current->id,
                    'roster_count' => $roster->count(), 'first_opened_at' => $now->toIso8601String(),
                    'late_deadline_at' => $window->late_deadline_at->toIso8601String(),
                ],
                'occurred_at' => $now, 'audit_delivery_status' => 'pending',
            ])->save();

            return $window;
        }, 3);
    }

    /** Computed read guard: no evidence mutation or misleading open flag after cancellation/change/expiry. */
    public function availability(ClassSession $session, ?AttendanceWindow $window): string
    {
        if ($session->status === 'cancelled') {
            return 'cancelled';
        }
        if ($window === null || $window->first_opened_at === null) {
            return 'not_recorded';
        }
        if ($window->suspended_at !== null) {
            return 'suspended';
        }
        if (! in_array(config('attendance.academic_time_semantics'), ['utc_instant', 'malaysia_wall_clock'], true)) {
            return 'timezone_unconfigured';
        }
        $schedule = $this->times->resolve($session);
        if ($schedule['schedule_semantics'] !== $window->schedule_semantics
            || ! $schedule['starts_at']->equalTo($window->scheduled_starts_at)
            || ! $schedule['ends_at']->equalTo($window->scheduled_ends_at)) {
            return 'schedule_changed';
        }
        if ($window->state === AttendanceWindowState::Closed) {
            return 'closed';
        }
        if (CarbonImmutable::now('UTC')->gte($window->scheduled_ends_at)) {
            return 'expired';
        }

        return 'open';
    }
}
