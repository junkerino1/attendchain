<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Enums\AttendanceWindowState;
use App\Models\AcademicTerm;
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

    public function publishedSessions(): Builder
    {
        return ClassSession::query()->select('class_sessions.*')
            ->join('timetable_slots as m2_slot', 'm2_slot.id', '=', 'class_sessions.timetable_slot_id')
            ->join('timetables as m2_timetable', 'm2_timetable.id', '=', 'm2_slot.timetable_id')
            ->join('classes as m2_class', 'm2_class.id', '=', 'm2_slot.class_id')
            ->join('course_offerings as m2_offering', 'm2_offering.id', '=', 'm2_class.course_offering_id')
            ->where('m2_timetable.status', 'published')
            ->whereColumn('m2_offering.academic_term_id', 'm2_timetable.academic_term_id')
            ->with(AttendanceEligibilityService::RELATIONS);
    }

    public function sessions(User $actor, array $filters): Builder
    {
        $query = $this->publishedSessions();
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
            $query->where(function ($q) use ($actor): void {
                $q->whereIn('class_sessions.id', AttendanceRecord::select('class_session_id')
                    ->where('academic_snapshot->course_faculty_id', $actor->admin->faculty_id))
                    ->orWhere(function ($unfrozen) use ($actor): void {
                        $unfrozen->whereNotIn('class_sessions.id', AttendanceWindow::select('class_session_id'))
                            ->whereHas('timetableSlot.class.courseOffering.course', fn ($course) => $course->where('faculty_id', $actor->admin->faculty_id));
                    });
            });
        } else {
            abort(403, 'Attendance access requires a supported role and faculty assignment.');
        }
        if ($role === 'admin' && isset($filters['tutor_id'])) {
            $query->where(fn ($q) => $q->where('m2_class.tutor_id', $filters['tutor_id'])
                ->orWhereIn('class_sessions.id', AttendanceWindow::select('class_session_id')->where('assigned_tutor_id', $filters['tutor_id'])));
        }
        if ($role === 'admin' && isset($filters['student_id'])) {
            $studentId = (int) $filters['student_id'];
            $query->where(fn ($q) => $q->whereIn('class_sessions.id', AttendanceRecord::select('class_session_id')->where('student_id', $studentId))
                ->orWhere(fn ($unopened) => $unopened->whereNotIn('class_sessions.id', AttendanceWindow::select('class_session_id')->whereNotNull('roster_frozen_at'))
                    ->whereHas('timetableSlot.class.academicGroups', fn ($groups) => $groups->whereColumn('academic_groups.academic_term_id', 'm2_timetable.academic_term_id')
                        ->whereHas('students', fn ($students) => $students->whereKey($studentId)->whereColumn('student_group.academic_term_id', 'academic_groups.academic_term_id')))));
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

        if (isset($filters['class_id'])) {
            $query->where('m2_class.id', $filters['class_id']);
        }
        if (isset($filters['course_id'])) {
            $query->where('m2_offering.course_id', $filters['course_id']);
        }
        if (isset($filters['academic_status'])) {
            $query->where('class_sessions.status', $filters['academic_status']);
        }
        if (isset($filters['academic_week'], $filters['academic_term_id'])) {
            $term = AcademicTerm::find($filters['academic_term_id']);
            if ($term === null) {
                $query->whereRaw('1=0');
            } else {
                $from = CarbonImmutable::parse($term->start_date->toDateString())->addDays(((int) $filters['academic_week'] - 1) * 7);
                $query->whereDate('class_sessions.session_date', '>=', $from->toDateString())
                    ->whereDate('class_sessions.session_date', '<=', min($from->addDays(6)->toDateString(), $term->end_date->toDateString()));
            }
        }
        if (isset($filters['search'])) {
            $search = '%'.addcslashes($filters['search'], '\\%_').'%';
            $query->where(fn ($q) => $q->where('m2_class.class_code', 'like', $search)
                ->orWhereHas('timetableSlot.class.courseOffering.course', fn ($c) => $c->where('code', 'like', $search)->orWhere('name', 'like', $search)));
        }
        if (isset($filters['window_state'])) {
            $windows = AttendanceWindow::select('class_session_id');
            if ($filters['window_state'] === 'not_recorded') {
                $query->whereNotIn('class_sessions.id', $windows);
            } else {
                $filters['window_state'] === 'suspended' ? $windows->whereNotNull('suspended_at')
                    : $windows->whereNull('suspended_at')->where('state', $filters['window_state']);
                $query->whereIn('class_sessions.id', $windows);
            }
        }
        if (isset($filters['verification_status'])) {
            $windows = AttendanceWindow::select('class_session_id');
            if ($filters['verification_status'] === 'not_recorded') {
                $query->whereNotIn('class_sessions.id', $windows);
            } else {
                $verified = $filters['verification_status'] === 'verified';
                $windows->whereHas('records');
                $verified ? $windows->whereDoesntHave('records', fn ($r) => $r->where('verification_status', 'pending'))
                    : $windows->whereHas('records', fn ($r) => $r->where('verification_status', 'pending'));
                $query->whereIn('class_sessions.id', $windows);
            }
        }

        return $query->orderBy('class_sessions.starts_at', ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc')->orderBy('class_sessions.id');
    }

    public function window(ClassSession $session): ?AttendanceWindow
    {
        return AttendanceWindow::where('class_session_id', $session->id)->first();
    }

    /** Freeze once for self-service opening or an explicit manual roster. */
    public function open(User $actor, ClassSession $session, bool $selfService = true, array $locationOverride = []): AttendanceWindow
    {
        return app(AttendanceCheckInGuard::class)->credentials(fn () => $this->openProtected($actor, $session, $selfService, $locationOverride));
    }

    private function openProtected(User $actor, ClassSession $session, bool $selfService = true, array $locationOverride = []): AttendanceWindow
    {
        abort_unless($this->policy->open($actor, $session), 403, 'Only the assigned tutor may open attendance.');
        abort_unless(! $selfService || config('attendance.opening_enabled') === true, 503,
            'Attendance opening is disabled by M2 operational configuration.');

        return DB::transaction(function () use ($actor, $session, $selfService, $locationOverride): AttendanceWindow {
            // Lock the existing parent even before an attendance window exists: serializes first-open requests.
            $current = ClassSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $current->load(array_merge(AttendanceEligibilityService::RELATIONS, ['venue', 'timetableSlot.venue']));
            abort_unless($this->policy->open($actor, $current), 403, 'Tutor assignment changed.');
            $this->eligibility->assertAcademicSession($current);
            abort_if(AttendanceWindow::where('class_session_id', $current->id)->exists(), 409,
                'Attendance already has a window; the original opening and roster are preserved.');
            $schedule = $this->times->resolve($current);
            $now = CarbonImmutable::now('UTC');
            if ($selfService) {
                $this->times->assertOpeningAllowed($schedule, $now);
            } else {
                abort_unless($now->gte($schedule['starts_at']) && $now->lte($schedule['correction_deadline_at']), 422, 'Manual recording is outside the authorised period.');
            }
            $roster = $this->eligibility->roster($current);
            abort_if($roster->isEmpty(), 409, 'Attendance cannot open with an empty eligible roster.');
            $venue = $current->venue ?? $current->timetableSlot?->venue;
            $hasOverrideCoords = isset($locationOverride['latitude'], $locationOverride['longitude']);
            $hasVenueCoords = $venue?->latitude !== null && $venue?->longitude !== null;
            $classLatitude = $hasOverrideCoords
                ? (float) $locationOverride['latitude']
                : ($hasVenueCoords ? (float) $venue->latitude : null);
            $classLongitude = $hasOverrideCoords
                ? (float) $locationOverride['longitude']
                : ($hasVenueCoords ? (float) $venue->longitude : null);
            $geofenceRadius = isset($locationOverride['geofence_radius_meters'])
                ? (int) $locationOverride['geofence_radius_meters']
                : ($venue?->geofence_radius_meters !== null
                    ? (int) $venue->geofence_radius_meters
                    : (int) round(max(1, (float) config('attendance.geofence_radius_meters', 50))));
            $pin = app(AttendanceCheckInGuard::class)->newPin();
            $window = new AttendanceWindow;
            $window->forceFill([
                'class_session_id' => $current->id, 'state' => $selfService ? AttendanceWindowState::Open : AttendanceWindowState::NotOpened,
                'assigned_tutor_id' => $current->timetableSlot->class->tutor_id,
                'assigned_tutor_user_id' => $current->timetableSlot->class->tutor->user_id,
                'scheduled_starts_at' => $schedule['starts_at'], 'scheduled_ends_at' => $schedule['ends_at'],
                'schedule_timezone' => $schedule['schedule_timezone'], 'schedule_semantics' => $schedule['schedule_semantics'],
                'correction_deadline_at' => $schedule['correction_deadline_at'],
                'first_opened_at' => $selfService ? $now : null, 'opened_by_user_id' => $selfService ? $actor->id : null,
                'late_deadline_at' => $selfService ? $this->times->lateDeadline($schedule, $now) : null,
                'roster_frozen_at' => $now, 'pin_hash' => $selfService ? Hash::make($pin) : null,
                'pin_ciphertext' => $selfService ? $pin : null, 'pin_version' => 1, 'credential_version' => 1,
                'class_latitude' => $classLatitude, 'class_longitude' => $classLongitude,
                'geofence_radius_meters' => $geofenceRadius,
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
                app(AttendanceHistory::class)->record($window, $record, $actor,
                    'attendance.roster_record_created', null, app(AttendanceHistory::class)->snapshot($record));
            }
            // Deliberate allowlist: credential and student personal data never enter the event.
            $change = new AttendanceRecordChange;
            $change->forceFill([
                'event_id' => (string) Str::uuid(), 'operation_id' => (string) Str::uuid(),
                'attendance_window_id' => $window->id, 'event_type' => $selfService ? 'attendance.opened' : 'attendance.manual_roster_created',
                'actor_user_id' => $actor->id, 'actor_type' => 'human', 'before_values' => null,
                'after_values' => [
                    'state' => $selfService ? 'open' : 'not_opened', 'class_session_id' => $current->id,
                    'roster_count' => $roster->count(), 'first_opened_at' => $selfService ? $now->toIso8601String() : null,
                    'late_deadline_at' => $window->late_deadline_at?->toIso8601String(),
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
        if ($window === null) {
            return 'not_recorded';
        }
        if ($window->suspended_at !== null) {
            return 'suspended';
        }
        if (! in_array(config('attendance.academic_time_semantics'), ['utc_instant', 'malaysia_wall_clock'], true)) {
            return 'timezone_unconfigured';
        }
        $session->loadMissing(AttendanceEligibilityService::RELATIONS);
        $slot = $session->timetableSlot;
        if ($slot?->timetable?->status !== 'published'
            || $slot->class->courseOffering->academic_term_id !== $slot->timetable->academic_term_id
            || $slot->class->academicGroups->contains(fn ($group) => $group->academic_term_id !== $slot->timetable->academic_term_id)) {
            return 'academic_changed';
        }
        $schedule = $this->times->resolve($session);
        if ($schedule['schedule_semantics'] !== $window->schedule_semantics
            || ! $schedule['starts_at']->equalTo($window->scheduled_starts_at)
            || ! $schedule['ends_at']->equalTo($window->scheduled_ends_at)) {
            return 'schedule_changed';
        }
        if ((int) $session->timetableSlot->class->tutor_id !== (int) $window->assigned_tutor_id) {
            return 'assignment_changed';
        }
        if ($window->state === AttendanceWindowState::Closed) {
            return 'closed';
        }
        if ($window->first_opened_at === null) {
            return 'manual_recording';
        }
        if (CarbonImmutable::now('UTC')->gte($window->scheduled_ends_at)) {
            return 'expired';
        }

        return 'open';
    }
}
