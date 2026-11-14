<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Mutable validation context passed through the Leave Application validation chain.
 */

namespace App\Patterns\Chain\Contexts;

use App\Models\LeaveQuota;
use App\Models\Student;

class LeaveValidationContext
{
    /** @var array<string, array<int, string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $metadata = [];

    public int $calculatedDays = 1;

    public ?int $resolvedAcademicTermId = null;

    public ?int $resolvedCourseOfferingId = null;

    public ?LeaveQuota $resolvedQuota = null;

    public function __construct(
        public readonly Student $student,
        public readonly string $leaveType,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly ?int $academicTermId = null,
        public readonly ?int $courseOfferingId = null,
        public readonly ?int $classSessionId = null,
    ) {
        $this->resolvedAcademicTermId = $academicTermId;
        $this->resolvedCourseOfferingId = $courseOfferingId;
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

    public function setMeta(string $key, mixed $value): void
    {
        $this->metadata[$key] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return $this->metadata;
    }
}
