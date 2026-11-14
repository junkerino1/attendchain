<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Standardized output Data Transfer Object returned by all AnalyticsReportStrategy implementations.
 */

namespace App\Patterns\Strategy\DTO;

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
    public function toArray(): array
    {
        return [
            'strategy' => $this->strategyKey,
            'title' => $this->title,
            'summary' => $this->summary,
            'rows' => $this->rows,
            'chart_data' => $this->chartData,
            'data_sources' => $this->dataSources,
            'generated_at' => $this->generatedAt,
        ];
    }
}
