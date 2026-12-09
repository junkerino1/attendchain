<?php

/** Author: LIM SHEREEN (2509846) | Resolve credentials, then delegate to the existing authoritative lifecycle. */

namespace App\Services\Attendance;

use App\DTOs\Attendance\CheckInContext;
use App\Exceptions\AttendanceCheckInFailure;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\User;
use App\Services\Attendance\Strategies\PinCheckInStrategy;
use App\Services\Attendance\Strategies\QrCheckInStrategy;
use Carbon\CarbonImmutable;

class AttendanceCheckInResolver
{
    public function __construct(private AttendanceCheckInGuard $guard, private AttendanceLifecycleService $lifecycle,
        private AttendanceService $attendance, private QrCheckInStrategy $qr, private PinCheckInStrategy $pin) {}

    public function submit(User $actor, string $method, string $credential, ?CheckInContext $context = null): AttendanceRecord
    {
        abort_unless($actor->getRawOriginal('role') === 'student' && $actor->student !== null, 403);
        if ($method === 'pin') {
            throw new AttendanceCheckInFailure('QR_JWT_REQUIRED');
        }
        abort_unless($method === 'qr', 422, 'Unsupported attendance method.');

        $now = CarbonImmutable::now('UTC');
        $inspected = $this->qr->inspect($credential, $now);
        if ($inspected['status'] === 'code_only') {
            throw new AttendanceCheckInFailure('QR_JWT_REQUIRED');
        }
        if ($inspected['status'] === 'invalid' || ! is_array($inspected['claims'])) {
            throw new AttendanceCheckInFailure('INVALID_QR');
        }
        $windowId = $inspected['claims']['wid'] ?? null;
        $window = is_numeric($windowId) ? AttendanceWindow::find((int) $windowId) : null;
        $condition = $window ? $this->qr->condition($window, $credential, $now) : 'invalid';
        if ($condition === 'code_only') {
            throw new AttendanceCheckInFailure('QR_JWT_REQUIRED');
        }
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

        return $this->lifecycle->checkIn($actor, $window->classSession, 'qr', $credential, $context);
    }
}
