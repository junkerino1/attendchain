<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Enums\AttendanceWindowState;
use App\Exceptions\AttendanceCheckInFailure;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\User;
use App\Policies\AttendanceWindowPolicy;
use App\Services\Attendance\Strategies\PinCheckInStrategy;
use App\Services\Attendance\Strategies\QrCheckInStrategy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceLifecycleService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceWindowPolicy $policy,
        private readonly AttendanceEligibilityService $eligibility,
        private readonly AttendanceHistory $history,
        private readonly AttendanceLeaveService $leaves,
        private readonly QrCheckInStrategy $qr,
        private readonly PinCheckInStrategy $pin,
    ) {}

    /** Universal lock order: academic session, attendance window, then roster records by ID. */
    private function locked(ClassSession $session, callable $operation): mixed
    {
        return DB::transaction(function () use ($session, $operation) {
            $current = ClassSessionLock::acquire($session->id);
            $current->load(AttendanceEligibilityService::RELATIONS);
            $window = AttendanceWindow::where('class_session_id', $current->id)->lockForUpdate()->firstOrFail();

            return $operation($current, $window);
        }, 3);
    }

    public function assertTutor(User $actor, ClassSession $session, AttendanceWindow $window, bool $deadline = false): void
    {
        abort_unless($this->policy->manage($actor, $session, $window), 403, 'An authorised assigned or historical tutor is required.');
        if ($deadline) {
            abort_if(CarbonImmutable::now('UTC')->gt($window->correction_deadline_at), 403, 'The tutor correction period has expired.');
        }
    }

    /** A failed operation returns normally from the transaction so suspension evidence is not rolled back. */
    private function selfServiceState(ClassSession $session, AttendanceWindow $window): string
    {
        $state = $this->attendance->availability($session, $window);
        if (in_array($state, ['cancelled', 'schedule_changed', 'assignment_changed', 'academic_changed'], true) && $window->suspended_at === null) {
            $window->forceFill(['suspended_at' => CarbonImmutable::now('UTC'), 'suspension_reason' => $state,
                'credential_version' => $window->credential_version + 1])->save();
            $this->history->record($window, null, null, 'attendance.suspended', null, ['cause' => $state]);
        }

        return $state;
    }

    public function credentials(User $actor, ClassSession $session, bool $regenerate = false): array
    {
        return app(AttendanceCheckInGuard::class)->credentials(fn () => $this->credentialsProtected($actor, $session, $regenerate));
    }

    public function checkIn(User $actor, ClassSession $session, string $method, string $credential): AttendanceRecord
    {
        abort_unless($actor->getRawOriginal('role') === 'student' && $actor->student !== null, 403);
        $run = fn () => $this->checkInProtected($actor, $session, $method, $credential);

        return $method === 'pin' ? app(AttendanceCheckInGuard::class)->pin($actor, $run) : $run();
    }

    private function credentialsProtected(User $actor, ClassSession $session, bool $regenerate = false): array
    {
        $result = $this->locked($session, function ($current, $window) use ($actor, $regenerate) {
            $this->assertTutor($actor, $current, $window);
            $state = $this->selfServiceState($current, $window);
            if ($state !== 'open') {
                return ['error' => $state];
            }
            if ($regenerate) {
                do {
                    $pin = app(AttendanceCheckInGuard::class)->newPin();
                } while (Hash::check($pin, $window->pin_hash));
                $window->forceFill(['pin_hash' => Hash::make($pin), 'pin_ciphertext' => $pin,
                    'pin_version' => $window->pin_version + 1, 'credential_version' => $window->credential_version + 1])->save();
                $this->history->record($window, null, $actor, 'attendance.credentials_regenerated', null,
                    ['credentials_rotated' => true], 'Tutor regenerated credentials.');
            }

            return ['window_id' => $window->id, 'session_id' => $current->id, 'server_time' => CarbonImmutable::now('UTC')->toIso8601String(),
                'pin_expires_at' => $window->scheduled_ends_at->toIso8601String(), 'pin' => $window->pin_ciphertext,
                'qr' => $this->qr->issue($window, CarbonImmutable::now('UTC'))];
        });
        abort_if(isset($result['error']), 409, 'Attendance credentials are unavailable.');

        return $result;
    }

    private function checkInProtected(User $actor, ClassSession $session, string $method, string $credential): AttendanceRecord
    {
        abort_unless($actor->getRawOriginal('role') === 'student' && $actor->student !== null, 403);
        $result = $this->locked($session, function ($current, $window) use ($actor, $method, $credential) {
            $record = $window->records()->where('student_id', $actor->student->id)->lockForUpdate()->first();
            if ($record === null) {
                throw new AttendanceCheckInFailure('NOT_ELIGIBLE');
            }
            $state = $this->selfServiceState($current, $window);
            if ($state !== 'open') {
                return ['error' => 409, 'code' => AttendanceCheckInFailure::state($state)];
            }
            if ($record->outcome !== null) {
                throw new AttendanceCheckInFailure('ALREADY_RECORDED');
            }
            $now = CarbonImmutable::now('UTC');
            $strategy = match ($method) {
                'qr' => $this->qr, 'pin' => $this->pin, default => null
            };
            abort_unless($strategy !== null, 422, 'Unsupported attendance method.');
            $bucket = intdiv($now->getTimestamp(), 60);
            if ($method === 'pin') {
                $attempts = DB::table('attendance_pin_attempts')->where('attendance_window_id', $window->id)->where('minute_bucket', $bucket);
                $own = (clone $attempts)->where('user_id', $actor->id)->first();
                if (($own->failures ?? 0) >= 5 || (clone $attempts)->sum('failures') >= 100) {
                    return ['error' => 429, 'code' => 'RATE_LIMIT_EXCEEDED'];
                }
            }
            if (! $strategy->valid($window, $credential, $now)) {
                if ($method === 'pin') {
                    // All writers hold the same window lock. Commit failed-attempt counters before returning 422.
                    DB::table('attendance_pin_attempts')->updateOrInsert(
                        ['attendance_window_id' => $window->id, 'user_id' => $actor->id, 'minute_bucket' => $bucket],
                        ['failures' => ($own->failures ?? 0) + 1]);
                }

                return ['error' => 422, 'code' => $method === 'pin' ? 'INVALID_OR_EXPIRED_PIN' : 'INVALID_QR'];
            }
            $before = $this->history->snapshot($record);
            $record->forceFill(['outcome' => $now->lte($window->late_deadline_at) ? 'present' : 'late',
                'recording_method' => $method, 'checked_in_at' => $now, 'recorded_at' => $now,
                'recorded_by_user_id' => $actor->id, 'verification_status' => 'pending', 'version' => $record->version + 1])->save();
            $this->history->record($window, $record, $actor, 'attendance.checked_in', $before, $this->history->snapshot($record));

            return $record;
        });
        if (is_array($result) && isset($result['code'])) {
            throw new AttendanceCheckInFailure($result['code'], $result['error'], $result['error'] === 429 ? 60 - (CarbonImmutable::now('UTC')->getTimestamp() % 60) : null);
        }
        if (is_array($result)) {
            abort($result['error'], $result['error'] === 429 ? 'PIN attempt limit reached; retry in the next minute.' : 'Attendance check-in is unavailable or the credential is invalid.');
        }

        return $result;
    }

    /** Explicit early tutor close is allowed. Scheduled close uses persisted end and never creates unopened windows. */
    public function close(?User $actor, ClassSession $session, string $reason, bool $manualFinalization = false): AttendanceWindow
    {
        $result = $this->locked($session, function ($current, $window) use ($actor, $reason, $manualFinalization) {
            if ($actor !== null) {
                $this->assertTutor($actor, $current, $window, true);
            } else {
                abort_unless($window->first_opened_at !== null && CarbonImmutable::now('UTC')->gte($window->scheduled_ends_at), 409);
            }
            if ($window->finalized_at !== null) {
                return $window;
            }
            if ($manualFinalization) {
                abort_unless($actor !== null && $window->first_opened_at === null, 409, 'Use closure for an opened attendance window.');
                abort_if(CarbonImmutable::now('UTC')->lt($window->scheduled_ends_at), 422, 'Manual roster finalisation requires an ended class.');
                $this->eligibility->assertAcademicSession($current);
            } else {
                abort_unless($window->first_opened_at !== null, 409, 'An unopened manual roster requires explicit manual finalisation.');
                $state = $this->selfServiceState($current, $window);
                if (! in_array($state, ['open', 'expired'], true)) {
                    return ['error' => true];
                }
            }
            $operation = (string) Str::uuid();
            foreach ($window->records()->orderBy('id')->lockForUpdate()->get() as $record) {
                if ($record->outcome !== null) {
                    continue;
                }
                $before = $this->history->snapshot($record);
                $leave = $this->leaves->applicable($record);
                $record->forceFill(['outcome' => $leave ? 'excused' : 'absent', 'recording_method' => $leave ? 'leave' : 'automatic',
                    'leave_request_id' => $leave?->id, 'recorded_at' => CarbonImmutable::now('UTC'), 'recorded_by_user_id' => $actor?->id,
                    'verification_status' => 'pending', 'version' => $record->version + 1])->save();
                $this->history->record($window, $record, $actor, $leave ? 'attendance.excused' : 'attendance.absence_recorded',
                    $before, $this->history->snapshot($record), $reason, $operation);
            }
            $window->forceFill(['state' => AttendanceWindowState::Closed, 'closed_at' => CarbonImmutable::now('UTC'),
                'closed_by_user_id' => $actor?->id, 'close_reason' => $reason, 'finalized_at' => CarbonImmutable::now('UTC'),
                'credential_version' => $window->credential_version + 1, 'pin_hash' => null, 'pin_ciphertext' => null])->save();
            $this->history->record($window, null, $actor, 'attendance.closed', null,
                ['state' => 'closed', 'finalized' => true], $reason, $operation);

            return $window;
        });
        abort_if(is_array($result), 409, 'Attendance is suspended and requires academic review.');

        return $result;
    }

    public function manual(User $actor, ClassSession $session, int $studentId, string $outcome, string $reason): AttendanceRecord
    {
        return app(AttendanceCheckInGuard::class)->credentials(fn () => $this->manualProtected($actor, $session, $studentId, $outcome, $reason));
    }

    private function manualProtected(User $actor, ClassSession $session, int $studentId, string $outcome, string $reason): AttendanceRecord
    {
        return DB::transaction(function () use ($actor, $session, $studentId, $outcome, $reason) {
            $current = ClassSessionLock::acquire($session->id);
            $window = $this->attendance->window($current) ?? $this->attendance->open($actor, $current, false);

            return $this->locked($current, function ($current, $window) use ($actor, $studentId, $outcome, $reason) {
                $this->assertTutor($actor, $current, $window, true);
                $this->eligibility->assertAcademicSession($current);
                abort_if(CarbonImmutable::now('UTC')->lt($window->scheduled_starts_at), 422, 'Cannot manually record a future class.');
                $record = $window->records()->where('student_id', $studentId)->lockForUpdate()->first();
                abort_unless($record !== null, 422, 'Student is outside the frozen roster.');
                abort_if($record->outcome !== null, 409, 'Use a versioned correction for an existing outcome.');

                return $this->writeOutcome($actor, $window, $record, $outcome, $reason, 'attendance.manually_recorded');
            });
        }, 3);
    }

    private function writeOutcome(User $actor, AttendanceWindow $window, AttendanceRecord $record,
        string $outcome, string $reason, string $event): AttendanceRecord
    {
        $leave = $outcome === 'excused' ? $this->leaves->applicable($record) : null;
        abort_if($outcome === 'excused' && $leave === null, 422, 'Excused attendance requires applicable committed approved leave.');
        $before = $this->history->snapshot($record);
        $record->forceFill(['outcome' => $outcome, 'recording_method' => $record->recording_method ?? 'manual',
            'recorded_at' => CarbonImmutable::now('UTC'), 'recorded_by_user_id' => $actor->id,
            'leave_request_id' => $leave?->id, 'verification_status' => 'pending',
            'verified_by_user_id' => null, 'verified_at' => null, 'version' => $record->version + 1])->save();
        // checked_in_at and original QR/PIN method survive corrections; old verification remains in before_values.
        $this->history->record($window, $record, $actor, $event, $before, $this->history->snapshot($record), $reason);

        return $record;
    }

    public function correct(User $actor, AttendanceRecord $record, string $outcome, string $reason, int $version): AttendanceRecord
    {
        return $this->locked($record->classSession, function ($current, $window) use ($actor, $record, $outcome, $reason, $version) {
            $this->assertTutor($actor, $current, $window, true);
            $this->eligibility->assertAcademicSession($current);
            abort_if(CarbonImmutable::now('UTC')->lt($window->scheduled_starts_at), 422);
            $currentRecord = $window->records()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            abort_unless($currentRecord->version === $version, 409, 'Record changed; reload before correcting.');

            return $this->writeOutcome($actor, $window, $currentRecord, $outcome, $reason, 'attendance.corrected');
        });
    }

    public function verify(User $actor, ClassSession $session, ?int $recordId = null): array
    {
        return $this->locked($session, function ($current, $window) use ($actor, $recordId) {
            $this->assertTutor($actor, $current, $window);
            $this->eligibility->assertAcademicSession($current);
            abort_unless($window->suspended_at === null && $window->finalized_at !== null && CarbonImmutable::now('UTC')->gte($window->scheduled_ends_at), 409,
                'Verification requires an ended, explicitly finalised roster.');
            $records = $window->records()->when($recordId !== null, fn ($q) => $q->whereKey($recordId))->orderBy('id')->lockForUpdate()->get();
            abort_if($records->isEmpty() || $records->contains(fn ($record) => $record->outcome === null), 409, 'Unresolved attendance cannot be verified.');
            $operation = (string) Str::uuid();
            foreach ($records as $record) {
                $this->leaves->reconcileRecord($window, $record);
                if ($record->verification_status->value === 'verified') {
                    continue;
                }
                $before = $this->history->snapshot($record);
                $record->forceFill(['verification_status' => 'verified', 'verified_by_user_id' => $actor->id,
                    'verified_at' => CarbonImmutable::now('UTC'), 'version' => $record->version + 1])->save();
                $this->history->record($window, $record, $actor,
                    $recordId === null ? 'attendance.bulk_verified' : 'attendance.verified',
                    $before, $this->history->snapshot($record), null, $operation);
            }

            return $records->all();
        });
    }

    public function finalizeExpired(): array
    {
        $counts = ['finalized' => 0, 'blocked' => 0];
        AttendanceWindow::where('state', 'open')->whereNotNull('first_opened_at')->whereNull('finalized_at')
            ->where('scheduled_ends_at', '<=', CarbonImmutable::now('UTC'))->orderBy('id')
            ->chunkById(100, function ($windows) use (&$counts): void {
                foreach ($windows as $window) {
                    try {
                        $this->close(null, $window->classSession, 'Scheduled attendance expiration.');
                        $counts['finalized']++;
                    } catch (ValidationException) {
                        $counts['blocked']++;
                    } catch (HttpException $exception) {
                        if (! in_array($exception->getStatusCode(), [409, 503], true)) {
                            throw $exception;
                        }
                        $counts['blocked']++;
                    }
                }
            });

        return $counts;
    }

    /** Review can restore credentials only after M1 restores the original frozen schedule and assignment. */
    public function review(User $actor, ClassSession $session, string $reason): AttendanceWindow
    {
        return $this->locked($session, function ($current, $window) use ($actor, $reason) {
            $this->assertTutor($actor, $current, $window, true);
            abort_unless($window->suspended_at !== null, 409, 'No suspended attendance window requires review.');
            $this->eligibility->assertAcademicSession($current);
            $schedule = app(AcademicSessionTimeResolver::class)->resolve($current);
            abort_unless($schedule['starts_at']->equalTo($window->scheduled_starts_at)
                && $schedule['ends_at']->equalTo($window->scheduled_ends_at)
                && $schedule['schedule_semantics'] === $window->schedule_semantics
                && (int) $current->timetableSlot->class->tutor_id === (int) $window->assigned_tutor_id,
                409, 'M1 must restore the frozen schedule and tutor before this window can resume.');
            $before = ['suspended_at' => $window->suspended_at->toIso8601String(), 'suspension_reason' => $window->suspension_reason];
            $window->forceFill(['suspended_at' => null, 'suspension_reason' => null,
                'credential_version' => $window->credential_version + 1])->save();
            $this->history->record($window, null, $actor, 'attendance.suspension_reviewed', $before, ['suspended' => false], $reason);

            return $window;
        });
    }
}
