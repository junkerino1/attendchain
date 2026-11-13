<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TimetableAudit
{
    private readonly string $operationId;

    private function __construct(
        private readonly string $source,
        private readonly ?string $termCode,
        private readonly ?string $academicLevel,
        private readonly string $operation,
    ) {
        $this->operationId = (string) Str::uuid();
    }

    public static function start(
        string $source,
        ?string $termCode = null,
        ?string $academicLevel = null,
        string $operation = 'generate',
        array $details = [],
    ): self {
        $audit = new self($source, $termCode, $academicLevel, $operation);
        $audit->write('started', $details);

        return $audit;
    }

    public function write(string $outcome, array $details = []): void
    {
        // One line per event. The operation ID ties the start to its final result.
        Log::build([
            'driver' => 'single',
            'path' => config('timetable.audit_path', storage_path('logs/timetable-operations.txt')),
            'locking' => true,
        ])->info("timetable.{$this->operation}.{$outcome}", [
            'operation_id' => $this->operationId,
            'source' => $this->source,
            'term_code' => $this->termCode,
            'academic_level' => $this->academicLevel,
        ] + $details);
    }
}
