<?php

/** Author: LIM SHEREEN (2509846) | Expected missing M2 PIN guard; security remains fail-closed. */

namespace App\Exceptions;

class AttendancePinUnavailable extends AttendanceCheckInFailure
{
    public function __construct()
    {
        parent::__construct('SERVICE_UNAVAILABLE');
    }
}
