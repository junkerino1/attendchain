<?php

/** Author: LIM SHEREEN (2509846) | Resolve credentials, then delegate to the existing authoritative lifecycle. */

namespace App\Services\Attendance;

use App\Exceptions\AttendanceCheckInFailure;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\User;
use App\Services\Attendance\Strategies\PinCheckInStrategy;
use App\Services\Attendance\Strategies\QrCheckInStrategy;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceCheckInResolver
{
    public function __construct(private AttendanceCheckInGuard $guard, private AttendanceLifecycleService $lifecycle,
        private AttendanceService $attendance, private QrCheckInStrategy $qr, private PinCheckInStrategy $pin) {}

    public function submit(User $actor, string $method, string $credential): AttendanceRecord
    {
        abort_unless($actor->getRawOriginal('role') === 'student' && $actor->student !== null, 403);
        abort_unless(in_array($method, ['qr', 'pin'], true), 422, 'Unsupported attendance method.');
        if ($method === 'pin') {
            return $this->guard->pin($actor, fn () => $this->resolvePin($actor, $credential), true);
        }

        return (function () use ($actor, $credential) {
            $id = $this->qr->windowHint($credential);
            $window = $id ? AttendanceWindow::find($id) : null;
            $condition = $window ? $this->qr->condition($window, $credential, CarbonImmutable::now('UTC')) : 'invalid';
            if ($condition === 'invalid') {
                throw new AttendanceCheckInFailure('INVALID_QR');
            }
            if (! $window->records()->where('student_id', $actor->student->id)->exists()) {
                throw new AttendanceCheckInFailure('NOT_ELIGIBLE');
            }
            if ($condition === 'expired') {
                // A signed old token cannot authorise recording; only the student's own frozen session may be described.
                $state = $this->attendance->availability($window->classSession, $window);
                throw new AttendanceCheckInFailure($state === 'open' ? 'EXPIRED_CREDENTIAL' : AttendanceCheckInFailure::state($state), 422);
            }

            return $this->lifecycle->checkIn($actor, $window->classSession, 'qr', $credential);
        })();
    }

    private function resolvePin(User $actor, string $credential): AttendanceRecord
    {
        if (preg_match('/^[0-9]{6}$/D', $credential) !== 1) {
            throw new AttendanceCheckInFailure('INVALID_PIN_FORMAT');
        }
        if (! in_array(config('attendance.academic_time_semantics'), ['utc_instant', 'malaysia_wall_clock'], true)) {
            throw new AttendanceCheckInFailure('SERVICE_UNAVAILABLE');
        }
        $now = CarbonImmutable::now('UTC');
        $windows = AttendanceWindow::where('state', 'open')->whereNull('suspended_at')->whereNotNull('first_opened_at')
            ->where('scheduled_ends_at', '>', $now)->whereHas('records', fn ($q) => $q->where('student_id', $actor->student->id))
            ->orderBy('id')->limit(33)->get();
        if ($windows->count() > 32) {
            throw new AttendanceCheckInFailure('AMBIGUOUS_PIN');
        }
        $matches = [];
        $activeCount = 0;
        foreach ($windows as $window) {
            try {
                $active = $this->attendance->availability($window->classSession, $window) === 'open';
            } catch (ValidationException|HttpException) {
                $active = false;
            }
            if ($active) {
                $activeCount++;
            }
            if ($active && $this->pin->valid($window, $credential, $now)) {
                $matches[] = $window;
            }
        }
        if (count($matches) > 1) {
            throw new AttendanceCheckInFailure('AMBIGUOUS_PIN');
        }
        if (count($matches) !== 1) {
            throw new AttendanceCheckInFailure($activeCount === 0 ? 'NO_ACTIVE_SESSION' : 'INVALID_OR_EXPIRED_PIN');
        }

        // Global credential mutex is held through the nested authoritative session/window/record locks.
        return $this->lifecycle->checkIn($actor, $matches[0]->classSession, 'pin', $credential);
    }
}
