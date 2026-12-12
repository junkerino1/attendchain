<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Public service-unavailable response; provider details never reach the attendance UI. */
class AttendanceLeaveUnavailable extends HttpException
{
    public function __construct()
    {
        parent::__construct(503, 'Approved leave information is temporarily unavailable. Please try again later.');
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json(['status' => 503, 'success' => false, 'message' => $this->getMessage(),
            'data' => ['code' => 'APPROVED_LEAVE_UNAVAILABLE'],
            'meta' => ['timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z')]], 503);
    }
}
