<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Immutable DTO representing an AI or rule-based audit log summary output.
 */

namespace App\DTOs\Audit;

readonly class AiSummaryResult
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $summary,
        public string $provider,
        public string $status,
        public ?string $model = null,
        public ?string $error = null,
        public array $metadata = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'summary' => $this->summary,
            'provider' => $this->provider,
            'status' => $this->status,
            'model' => $this->model,
            'error' => $this->error,
            'metadata' => $this->metadata,
        ];
    }
}
