<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Mutable validation context passed through the Tutor Class Replacement validation chain.
 */

namespace App\Patterns\Chain\Contexts;

use App\Models\ClassSession;
use App\Models\Teacher;
use App\Models\Venue;

class ReplacementValidationContext
{
    /** @var array<string, array<int, string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $conflictDetails = [];

    public bool $hasVenueConflict = false;

    public bool $hasTutorConflict = false;

    public ?int $resolvedCourseOfferingId = null;

    public function __construct(
        public readonly ClassSession $originalSession,
        public readonly Teacher $teacher,
        public readonly string $proposedDate,
        public readonly string $proposedStartTime,
        public readonly string $proposedEndTime,
        public readonly ?Venue $proposedVenue = null,
        public readonly bool $strictConflictRejection = false,
    ) {
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function setConflictDetail(string $key, mixed $value): void
    {
        $this->conflictDetails[$key] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function conflictDetails(): array
    {
        return $this->conflictDetails;
    }
}
