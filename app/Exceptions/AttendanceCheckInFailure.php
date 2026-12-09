<?php

/** Author: LIM SHEREEN (2509846) | Safe, stable M2 business errors without changing shared exception formatting. */

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceCheckInFailure extends HttpException
{
    private const ERRORS = [
        'NO_ACTIVE_SESSION' => [422, 'No attendance session is currently available. Please check with your tutor.'],
        'ATTENDANCE_NOT_OPEN' => [409, 'Attendance has not been opened by your tutor yet.'],
        'ATTENDANCE_CLOSED' => [409, 'This attendance session has ended. You can no longer check in.'],
        'INVALID_PIN_FORMAT' => [422, 'Please enter a valid six-digit attendance PIN.'],
        'INVALID_OR_EXPIRED_PIN' => [422, 'Invalid or expired attendance PIN. Please check with your tutor.'],
        'INVALID_QR' => [422, 'Invalid attendance QR code. Please scan the QR code provided by your tutor.'],
        'QR_JWT_REQUIRED' => [422, 'Attendance code-only check-in is disabled. Please scan the live attendance QR code with your phone.'],
        'MOBILE_DEVICE_REQUIRED' => [403, 'Attendance check-in is only permitted from a mobile phone. Laptop and desktop devices are not allowed.'],
        'EXPIRED_CREDENTIAL' => [422, 'This QR code has expired. Please scan the latest QR code.'],
        'ALREADY_RECORDED' => [409, 'Your attendance for this class has already been recorded.'],
        'NOT_ELIGIBLE' => [403, 'You are not eligible to check in for this attendance session.'],
        'SESSION_CANCELLED' => [409, 'This class has been cancelled. Attendance check-in is unavailable.'],
        'SESSION_SUSPENDED' => [409, 'Attendance check-in for this class is temporarily unavailable. Please contact your tutor.'],
        'RATE_LIMIT_EXCEEDED' => [429, 'Too many unsuccessful attempts. Please wait before trying again.'],
        'AMBIGUOUS_PIN' => [409, 'Unable to identify your class using this PIN. Please use QR Check-In instead.'],
        'SERVICE_UNAVAILABLE' => [503, 'Attendance check-in is temporarily unavailable. Please try again later.'],
    ];

    public function __construct(public readonly string $errorCode, ?int $status = null, public readonly ?int $retryAfterSeconds = null)
    {
        [$defaultStatus, $message] = self::ERRORS[$errorCode];
        parent::__construct($status ?? $defaultStatus, $message, null, $retryAfterSeconds ? ['Retry-After' => (string) $retryAfterSeconds] : []);
    }

    public static function state(string $state): string
    {
        return match ($state) {
            'closed', 'expired' => 'ATTENDANCE_CLOSED', 'manual_recording', 'not_recorded' => 'ATTENDANCE_NOT_OPEN',
            'cancelled' => 'SESSION_CANCELLED', 'timezone_unconfigured' => 'SERVICE_UNAVAILABLE', default => 'SESSION_SUSPENDED',
        };
    }

    public function render(Request $request): JsonResponse
    {
        $data = ['code' => $this->errorCode];
        if ($this->retryAfterSeconds !== null) {
            $data['retry_after_seconds'] = $this->retryAfterSeconds;
        }

        return response()->json(['status' => $this->getStatusCode(), 'success' => false, 'message' => $this->getMessage(),
            'data' => $data, 'meta' => ['timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z')]], $this->getStatusCode(), $this->getHeaders())
            ->header('Cache-Control', 'no-store, private');
    }
}
