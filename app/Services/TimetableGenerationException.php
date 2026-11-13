<?php

namespace App\Services;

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
