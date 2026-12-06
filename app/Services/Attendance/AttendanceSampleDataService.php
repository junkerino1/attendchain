<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Identifiable timetable demonstration data. */

namespace App\Services\Attendance;

use App\Models\AcademicTerm;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceSampleDataService
{
    public const GENERATOR = 'm2-timetable-demo-v1';

    public function __construct(private readonly AttendanceEligibilityService $eligibility,
        private readonly AcademicSessionTimeResolver $times, private readonly AttendanceHistory $history,
        private readonly AttendanceLeaveService $leaves) {}

    /** Fingerprint excludes credentials. The command also checks the server-selected schema. */
    public static function provenance(array $snapshot): ?array
    {
        $demo = $snapshot['demo'] ?? [];

        return ($demo['generator'] ?? null) === self::GENERATOR
            ? array_intersect_key($demo, array_flip(['generator', 'run_id', 'synthetic', 'reference_date', 'week', 'notice'])) : null;
    }

    public function target(): string
    {
        $db = DB::connection();
        if ($db->getDriverName() === 'mysql') {
            abort_unless($db->selectOne('SELECT DATABASE() selected_database')->selected_database === $db->getDatabaseName(), 409);
        }

        return hash('sha256', json_encode([$db->getDriverName(), $db->getConfig('host'),
            $db->getConfig('port'), $db->getDatabaseName()], JSON_THROW_ON_ERROR));
    }

    /** Seven-day blocks anchored to the term start; no existing M1 academic-week API was found. */
    public function week(string $termStart, string $date): int
    {
        return (int) floor(CarbonImmutable::parse($termStart, 'Asia/Kuala_Lumpur')
            ->diffInDays(CarbonImmutable::parse($date, 'Asia/Kuala_Lumpur'), false) / 7) + 1;
    }

    public function plan(int $termId, int $from = 1, ?int $to = null, ?string $reference = null): array
    {
        $term = AcademicTerm::findOrFail($termId);
        $start = $term->start_date->toDateString();
        $end = $term->end_date->toDateString();
        $now = DB::getDriverName() === 'mysql'
            ? CarbonImmutable::parse(DB::selectOne('SELECT UTC_TIMESTAMP() utc_now')->utc_now, 'UTC')
            : CarbonImmutable::now('UTC');
        $today = $now->setTimezone('Asia/Kuala_Lumpur')->toDateString();
        if ($reference !== null && (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $reference)
            || ! CarbonImmutable::hasFormat($reference, 'Y-m-d'))) {
            throw new InvalidArgumentException('Use an ISO reference date or omit it for real academic progress.');
        }
        $reference ??= $today;
        $cutoff = CarbonImmutable::parse($reference, 'Asia/Kuala_Lumpur')->endOfDay()->utc()->min($now);
        $progressDate = min($cutoff->setTimezone('Asia/Kuala_Lumpur')->toDateString(), $end);
        $currentWeek = max(0, $this->week($start, $progressDate));
        $termWeeks = $this->week($start, $end);
        $to ??= $currentWeek;
        if ($from < 1 || $to < 0 || ($to > 0 && $from > $to) || $to > $termWeeks) {
            throw new InvalidArgumentException('Week range must fit the actual academic term.');
        }
        $sessions = ClassSession::with(AttendanceEligibilityService::RELATIONS)
            ->whereHas('timetableSlot.timetable', fn ($q) => $q->where('academic_term_id', $termId)->where('status', 'published'))
            ->orderBy('session_date')->orderBy('id')->get();
        $rows = [];
        $skips = [];
        $currentWeekOrdinal = 0;
        foreach ($sessions as $session) {
            $week = $this->week($start, substr($session->getRawOriginal('session_date'), 0, 10));
            $reason = null;
            if (substr($session->getRawOriginal('session_date'), 0, 10) < $start || substr($session->getRawOriginal('session_date'), 0, 10) > $end) {
                $reason = 'outside_term';
            } elseif ($week < $from || $week > min($to, $currentWeek)) {
                $reason = 'outside_week_range';
            } elseif ($session->status === 'cancelled') {
                $reason = 'cancelled';
            } elseif (AttendanceWindow::where('class_session_id', $session->id)->exists()
                || AttendanceRecord::where('class_session_id', $session->id)->exists()) {
                $reason = 'existing_attendance';
            }
            if ($reason !== null) {
                $skips[$reason][] = $session->id;

                continue;
            }
            try {
                $schedule = $this->times->resolve($session);
            } catch (ValidationException) {
                $skips['invalid_schedule'][] = $session->id;

                continue;
            }
            if ($schedule['ends_at']->addMinute()->gt($cutoff)) {
                $skips['future_or_unfinished'][] = $session->id;

                continue;
            }
            try {
                $roster = $this->eligibility->roster($session);
                $tutor = $session->timetableSlot->class->tutor?->user;
                abort_unless($tutor !== null && $tutor->getRawOriginal('status') === 'active'
                    && $this->eligibility->assignedTutor($tutor, $session) && $roster->isNotEmpty(), 409);
            } catch (HttpException|ValidationException $exception) {
                $skips['invalid_academic_authority_or_roster'][] = $session->id;

                continue;
            }
            // No historical membership ledger exists. Require unchanged authority and membership rows predating the lesson.
            $evidence = $roster->all();
            $evidence[] = $session->timetableSlot->class;
            $links = DB::table('class_groups')->where('class_id', $session->timetableSlot->class_id)->get();
            $linksReliable = $links->isNotEmpty() && $links->every(function ($link) use ($schedule) {
                $epochs = DB::getDriverName() === 'mysql'
                    ? DB::table('class_groups')->where('id', $link->id)
                        ->selectRaw('UNIX_TIMESTAMP(created_at) created_epoch, UNIX_TIMESTAMP(updated_at) updated_epoch')->first() : null;
                foreach (['created_at', 'updated_at'] as $column) {
                    $epoch = $epochs === null ? ($link->$column === null ? null : CarbonImmutable::parse($link->$column, 'UTC')->getTimestamp())
                        : ($column === 'created_at' ? $epochs->created_epoch : $epochs->updated_epoch);
                    if ($epoch === null || (int) $epoch > $schedule['starts_at']->getTimestamp()) {
                        return false;
                    }
                }

                return true;
            });
            $reliable = collect($evidence)->every(function ($row) use ($schedule) {
                // MySQL TIMESTAMP values are returned in the connection timezone; compare epochs, not UTC-labelled raw clocks.
                $epochs = $row->getConnection()->getDriverName() === 'mysql'
                    ? $row->getConnection()->table($row->getTable())->where('id', $row->id)
                        ->selectRaw('UNIX_TIMESTAMP(created_at) created_epoch, UNIX_TIMESTAMP(updated_at) updated_epoch')->first() : null;
                foreach (['created_at', 'updated_at'] as $column) {
                    $raw = $row->getRawOriginal($column);
                    $epoch = $epochs === null ? ($raw === null ? null : CarbonImmutable::parse($raw, 'UTC')->getTimestamp())
                        : ($column === 'created_at' ? $epochs->created_epoch : $epochs->updated_epoch);
                    if ($epoch === null || (int) $epoch > $schedule['starts_at']->getTimestamp()) {
                        return false;
                    }
                }

                return true;
            });
            if (! $reliable || ! $linksReliable) {
                $skips['historical_eligibility_not_established'][] = $session->id;

                continue;
            }
            $fullyVerified = $week < $currentWeek || $currentWeekOrdinal++ % 2 === 0;
            foreach ($roster as $rosterIndex => $membership) {
                $group = $membership->academicGroup;
                $snapshot = ['academic_term_id' => $termId, 'academic_group_id' => $group->id,
                    'group_number' => $group->group_number, 'programme_id' => $group->cohort->programme_id,
                    'faculty_id' => $group->cohort->programme->faculty_id,
                    'course_faculty_id' => $session->timetableSlot->class->courseOffering->course->faculty_id,
                    'course_offering_id' => $session->timetableSlot->class->course_offering_id,
                    'class_id' => $session->timetableSlot->class_id];
                // Stable independent hashes vary students/courses/weeks without a repeated roster-position formula.
                $profile = $this->variation('profile:'.$membership->student_id, 20);
                $roll = $this->variation('outcome:'.$session->id.':'.$membership->student_id, 100);
                $absent = $profile === 0 ? 0 : ($profile === 1 ? 25 : 5);
                $late = $profile === 2 ? 25 : 8;
                $outcome = $roll < $absent ? 'absent' : ($roll < $absent + $late ? 'late' : 'present');
                $probe = (new AttendanceRecord)->forceFill(['student_id' => $membership->student_id,
                    'class_session_id' => $session->id, 'academic_snapshot' => $snapshot]);
                $leave = $this->leaves->applicable($probe);
                if ($leave !== null) {
                    $outcome = 'excused';
                }
                if ($outcome === 'late' && $schedule['starts_at']->addMinutes(21)->gte($schedule['ends_at'])) {
                    $outcome = 'present';
                }
                $verified = $fullyVerified || $rosterIndex % 2 === 0;
                $openedAt = $schedule['starts_at']->subSeconds(60 + $this->variation('open:'.$session->id, 780));
                $presentEnd = $schedule['starts_at']->addMinutes(15)->min($schedule['ends_at']->subSecond());
                $checkedIn = match ($outcome) {
                    'present' => $openedAt->addSeconds($this->variation('present:'.$session->id.':'.$membership->student_id,
                        (int) $openedAt->diffInSeconds($presentEnd) + 1)),
                    'late' => $schedule['starts_at']->addSeconds(901 + $this->variation('late:'.$session->id.':'.$membership->student_id,
                        (int) $schedule['starts_at']->diffInSeconds($schedule['ends_at']) - 901)),
                    default => null,
                };
                // The eligibility cutoff requires at least a minute after closure, so simulated verification is never future-dated.
                $verifiedAt = $verified ? $schedule['ends_at']->addSeconds(1 + $this->variation('verify:'.$session->id.':'.$membership->student_id, 59)) : null;
                $rows[] = compact('session', 'membership', 'snapshot', 'schedule', 'week', 'outcome', 'verified', 'leave', 'openedAt', 'checkedIn', 'verifiedAt');
            }
        }
        $summary = ['generator' => self::GENERATOR, 'database' => DB::connection()->getDatabaseName(),
            'target' => $this->target(), 'term_id' => $termId, 'term_code' => $term->code, 'reference_date' => $reference,
            'reference_is_real_time' => $reference === $today, 'current_academic_week' => $currentWeek, 'term_weeks' => $termWeeks,
            'week_rule' => 'floor(days_since_term_start / 7) + 1', 'weeks' => [],
            'eligible_students' => count(array_unique(array_map(fn ($r) => $r['membership']->student_id, $rows))),
            'teaching_classes' => count(array_unique(array_column(array_column($rows, 'snapshot'), 'class_id'))),
            'windows' => count(array_unique(array_map(fn ($r) => $r['session']->id, $rows))), 'records' => count($rows),
            'outcomes' => array_fill_keys(['present', 'late', 'absent', 'excused'], 0),
            'verification' => ['pending' => 0, 'verified' => 0], 'skipped' => $skips, 'distribution_version' => 2];
        for ($week = 1; $week <= $termWeeks; $week++) {
            $day = CarbonImmutable::parse($start)->addDays(($week - 1) * 7);
            $summary['weeks'][$week] = ['from' => $day->toDateString(), 'to' => $day->addDays(6)->toDateString(), 'records' => 0];
        }
        foreach ($rows as $row) {
            $summary['outcomes'][$row['outcome']]++;
            $summary['verification'][$row['verified'] ? 'verified' : 'pending']++;
            $summary['weeks'][$row['week']]['records']++;
        }
        $summary['history_records'] = $summary['windows'] * 2 + $summary['records'] + $summary['verification']['verified'];
        $summary['plan_hash'] = hash('sha256', json_encode([$summary, array_map(fn ($r) => [
            $r['session']->id, $r['membership']->id, $r['snapshot'], $r['outcome'], $r['verified'], $r['leave']?->id,
            $r['schedule']['starts_at']->toIso8601String(), $r['schedule']['ends_at']->toIso8601String(),
            $r['openedAt']->toIso8601String(), $r['checkedIn']?->toIso8601String(), $r['verifiedAt']?->toIso8601String(),
        ], $rows)], JSON_THROW_ON_ERROR));

        return ['summary' => $summary, 'rows' => $rows];
    }

    /** Operator-only synthetic import. No student requests, credentials or human audit actions are fabricated. */
    public function generate(int $term, int $from, ?int $to, ?string $reference, string $run,
        string $target, string $planHash, bool $demonstrationDatabase): array
    {
        abort_unless($demonstrationDatabase && Str::isUuid($run) && hash_equals($this->target(), $target), 403,
            'Explicit demonstration-database confirmation, run UUID and matching target are required.');
        abort_if(config('attendance.audit_delivery_enabled'), 409, 'External audit delivery must remain disabled.');

        return DB::transaction(function () use ($term, $from, $to, $reference, $run, $planHash) {
            // Only lock M2 tables. Unique session/student constraints are the final race barrier.
            AttendanceWindow::orderBy('id')->lockForUpdate()->get();
            $plan = $this->plan($term, $from, $to, $reference);
            abort_unless(hash_equals($plan['summary']['plan_hash'], $planHash), 409, 'The preview changed; inspect a new dry-run.');
            $groups = collect($plan['rows'])->groupBy(fn ($r) => $r['session']->id);
            foreach ($groups as $rows) {
                $first = $rows->first();
                $session = $first['session'];
                $schedule = $first['schedule'];
                $tutor = $session->timetableSlot->class->tutor;
                $demo = ['generator' => self::GENERATOR, 'run_id' => $run, 'synthetic' => true,
                    'reference_date' => $plan['summary']['reference_date'], 'week' => $first['week'],
                    'generated_at' => CarbonImmutable::now('UTC')->toIso8601String(),
                    'distribution_version' => 2,
                    'simulated_authority_user_id' => $tutor->user_id,
                    'notice' => 'Synthetic assignment demonstration; not evidence of actual student or tutor activity.'];
                $window = (new AttendanceWindow)->forceFill([
                    'class_session_id' => $session->id, 'state' => 'closed', 'assigned_tutor_id' => $tutor->id,
                    'assigned_tutor_user_id' => $tutor->user_id, 'scheduled_starts_at' => $schedule['starts_at'],
                    'scheduled_ends_at' => $schedule['ends_at'], 'schedule_timezone' => $schedule['schedule_timezone'],
                    'schedule_semantics' => $schedule['schedule_semantics'], 'correction_deadline_at' => $schedule['correction_deadline_at'],
                    'first_opened_at' => $first['openedAt'], 'late_deadline_at' => $schedule['starts_at']->addMinutes(15),
                    'roster_frozen_at' => $first['openedAt'], 'closed_at' => $schedule['ends_at'],
                    'finalized_at' => $schedule['ends_at'], 'close_reason' => self::GENERATOR.':'.$run,
                    'pin_hash' => null, 'pin_ciphertext' => null, 'pin_version' => 0, 'credential_version' => 0,
                ]);
                $window->save();
                $this->history->record($window, null, null, 'attendance.demo.opened', null,
                    ['demo' => $demo, 'roster_count' => $rows->count()], $demo['notice'], $run);
                foreach ($rows as $row) {
                    $checkedIn = $row['checkedIn'];
                    $record = (new AttendanceRecord)->forceFill([
                        'attendance_window_id' => $window->id, 'class_session_id' => $session->id,
                        'student_id' => $row['membership']->student_id, 'student_group_id' => $row['membership']->id,
                        'academic_group_id' => $row['membership']->academic_group_id, 'faculty_id' => $row['snapshot']['faculty_id'],
                        'academic_snapshot' => $row['snapshot'] + ['demo' => $demo], 'outcome' => $row['outcome'],
                        'recording_method' => $row['outcome'] === 'excused' ? 'leave' : 'manual',
                        'checked_in_at' => $checkedIn, 'recorded_at' => $checkedIn ?? $schedule['ends_at'],
                        'verification_status' => $row['verified'] ? 'verified' : 'pending',
                        // Synthetic authority reference only, explicitly labelled in immutable demo metadata.
                        'verified_by_user_id' => $row['verified'] ? $tutor->user_id : null,
                        'verified_at' => $row['verifiedAt'],
                        'leave_request_id' => $row['outcome'] === 'excused' ? $row['leave']->id : null,
                    ]);
                    $record->save();
                    $this->history->record($window, $record, null, 'attendance.demo.recorded', null,
                        $this->history->snapshot($record) + ['demo' => $demo], $demo['notice'], $run);
                    if ($row['verified']) {
                        $this->history->record($window, $record, null, 'attendance.demo.verified', null,
                            ['demo' => $demo, 'verification_status' => 'verified'], $demo['notice'], $run);
                    }
                }
                $this->history->record($window, null, null, 'attendance.demo.closed', null,
                    ['demo' => $demo, 'finalized' => true], $demo['notice'], $run);
            }

            return $plan['summary'] + ['run_id' => $run, 'inserted' => true];
        });
    }

    /** A deterministic bounded sample, never used to generate operational credentials. */
    private function variation(string $key, int $range): int
    {
        return (int) (hexdec(substr(hash('sha256', $key), 0, 7)) % max(1, $range));
    }

    /** Withdraw only pristine generated windows from official reports; immutable history is never deleted. */
    public function withdraw(string $run, string $target, bool $apply): array
    {
        abort_unless(Str::isUuid($run) && hash_equals($this->target(), $target), 403);

        return DB::transaction(function () use ($run, $apply) {
            $windows = AttendanceWindow::where('close_reason', self::GENERATOR.':'.$run)->orderBy('id')->lockForUpdate()->get();
            foreach ($windows as $window) {
                abort_if($window->changes()->where('event_type', 'not like', 'attendance.demo.%')->exists(), 409,
                    'A generated window has subsequent operational history; automatic withdrawal is prohibited.');
                foreach ($window->records as $record) {
                    abort_unless(($record->academic_snapshot['demo']['run_id'] ?? null) === $run
                        && ($record->academic_snapshot['demo']['generator'] ?? null) === self::GENERATOR, 409);
                }
            }
            if ($apply) {
                foreach ($windows as $window) {
                    if ($window->suspended_at !== null) {
                        continue;
                    }
                    $window->forceFill(['suspended_at' => CarbonImmutable::now('UTC'),
                        'suspension_reason' => self::GENERATOR.':withdrawn:'.$run])->save();
                    $this->history->record($window, null, null, 'attendance.demo.withdrawn', null,
                        ['run_id' => $run, 'official_reporting_excluded' => true], 'Synthetic sample withdrawn; history retained.', $run);
                }
            }

            return ['run_id' => $run, 'windows' => $windows->count(), 'withdrawn' => $apply,
                'history_deleted' => false, 'note' => 'Suspension excludes official totals; history remains visible and sessions stay reserved.'];
        });
    }
}
