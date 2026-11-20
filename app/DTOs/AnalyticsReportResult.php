<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Standardized output Data Transfer Object returned by all AnalyticsReportStrategy implementations.
 */

namespace App\DTOs;

class AnalyticsReportResult
{
    /**
     * @param  array<string, mixed>  $summary
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $chartData
     * @param  array<string, string>  $dataSources
     */
    public function __construct(
        public readonly string $strategyKey,
        public readonly string $title,
        public readonly array $summary,
        public readonly array $rows,
        public readonly array $chartData,
        public readonly array $dataSources,
        public readonly string $generatedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    private function dataStatus(): string
    {
        $source = $this->dataSources['attendance'] ?? $this->dataSources['leave'] ?? '';
        if (str_starts_with($source, 'unavailable')) return 'unavailable';
        if ($source === 'stub_fixture') return 'demo';
        if ($this->strategyKey === 'leave_trends') {
            return (($this->summary['leave']['total'] ?? 0) + ($this->summary['replacement']['total'] ?? 0)) === 0 ? 'empty' : 'available';
        }
        if ($this->strategyKey === 'low_attendance') return ($this->summary['total_evaluated'] ?? 0) === 0 ? 'empty' : 'available';
        return ($this->summary['total_classes'] ?? 0) === 0 ? 'empty' : 'available';
    }

    public function toArray(): array
    {
        return [
            'strategy' => $this->strategyKey,
            'title' => $this->title,
            'summary' => $this->summary,
            'rows' => $this->rows,
            'chart_data' => $this->chartData,
            'data_sources' => $this->dataSources,
            'data_status' => $this->dataStatus(),
            'chart_dimension' => match ($this->strategyKey) {
                'turn_up' => 'class',
                'leave_trends' => 'month',
                'low_attendance' => 'risk_band',
                default => null,
            },
            'generated_at' => $this->generatedAt,
        ];
    }
}
