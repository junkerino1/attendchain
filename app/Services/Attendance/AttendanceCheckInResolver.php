<?php

/** Author: LIM SHEREEN (2509846) | Resolve credentials, then delegate to the existing authoritative lifecycle. */

namespace App\Services\Attendance;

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
            abort_unless($window && $this->qr->valid($window, $credential, CarbonImmutable::now('UTC')), 422, 'Invalid or expired attendance QR credential.');

            return $this->lifecycle->checkIn($actor, $window->classSession, 'qr', $credential);
        })();
    }

    private function resolvePin(User $actor, string $credential): AttendanceRecord
    {
        abort_unless(preg_match('/^[0-9]{6}$/D', $credential) === 1, 422, 'Invalid PIN or no matching active attendance session.');
        $now = CarbonImmutable::now('UTC');
        $windows = AttendanceWindow::where('state', 'open')->whereNull('suspended_at')->whereNotNull('first_opened_at')
            ->where('scheduled_ends_at', '>', $now)->whereHas('records', fn ($q) => $q->where('student_id', $actor->student->id))
            ->orderBy('id')->limit(33)->get();
        abort_if($windows->count() > 32, 409, 'Too many eligible attendance sessions; please scan your tutor\'s QR code instead.');
        $matches = [];
        foreach ($windows as $window) {
            try {
                $active = $this->attendance->availability($window->classSession, $window) === 'open';
            } catch (ValidationException|HttpException) {
                $active = false;
            }
            if ($active && $this->pin->valid($window, $credential, $now)) {
                $matches[] = $window;
            }
        }
        abort_if(count($matches) > 1, 409, "This PIN matches more than one eligible attendance session. Please scan your tutor's QR code instead.");
        abort_if(count($matches) !== 1, 422, 'Invalid PIN or no matching active attendance session.');

        // Global credential mutex is held through the nested authoritative session/window/record locks.
        return $this->lifecycle->checkIn($actor, $matches[0]->classSession, 'pin', $credential);
    }
}
