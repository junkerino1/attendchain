<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Exceptions;

use DomainException;

class TimetableGenerationException extends DomainException
{
    public function __construct(
        public readonly string $status,
        string $message,
        public readonly ?int $classId = null,
    ) {
        parent::__construct($message);
    }
}
