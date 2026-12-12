<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Immutable filter Data Transfer Object passed into analytics strategies.
 */

namespace App\DTOs;

class AnalyticsFilter
{
    public function __construct(
        public readonly ?int $academicTermId = null,
        public readonly ?int $facultyId = null,
        public readonly ?int $courseOfferingId = null,
        public readonly ?string $dateFrom = null,
        public readonly ?string $dateTo = null,
        public readonly ?float $thresholdOverride = null,
        public readonly int $limit = 100,
        public readonly bool $scheduledCheck = false,
        public readonly ?int $studentId = null,
        public readonly ?int $tutorId = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            academicTermId: isset($data['academic_term_id']) && $data['academic_term_id'] !== '' ? (int) $data['academic_term_id'] : null,
            facultyId: isset($data['faculty_id']) && $data['faculty_id'] !== '' ? (int) $data['faculty_id'] : null,
            courseOfferingId: isset($data['course_offering_id']) && $data['course_offering_id'] !== '' ? (int) $data['course_offering_id'] : null,
            dateFrom: isset($data['date_from']) && $data['date_from'] !== '' ? (string) $data['date_from'] : null,
            dateTo: isset($data['date_to']) && $data['date_to'] !== '' ? (string) $data['date_to'] : null,
            thresholdOverride: isset($data['threshold']) && $data['threshold'] !== '' ? (float) $data['threshold'] : null,
            tutorId: isset($data['tutor_id']) && $data['tutor_id'] !== '' ? (int) $data['tutor_id'] : null,
            limit: isset($data['limit']) ? max(1, min(500, (int) $data['limit'])) : 100,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'academic_term_id' => $this->academicTermId,
            'faculty_id' => $this->facultyId,
            'tutor_id' => $this->tutorId,
            'course_offering_id' => $this->courseOfferingId,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'threshold' => $this->thresholdOverride,
            'limit' => min(500, $this->limit),
        ];
    }
}
