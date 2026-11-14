<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Concrete Strategy computing student leave request trends, quota utilization,
 *              and tutor class-replacement request trends via LeaveDataGatewayInterface.
 */

namespace App\Services\Analytics\Strategies;

use App\Contracts\Analytics\AnalyticsReportStrategy;
use App\Contracts\Integration\LeaveDataGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\DTOs\AnalyticsReportResult;

class LeaveReplacementTrendStrategy implements AnalyticsReportStrategy
{
    public function __construct(
        private readonly LeaveDataGatewayInterface $leaveGateway
    ) {
    }

    public function identifier(): string
    {
        return 'leave_trends';
    }

    public function title(): string
    {
        return 'Leave & Class-Replacement Trend Analysis';
    }

    public function calculate(AnalyticsFilter $filter): AnalyticsReportResult
    {
        $trendData = $this->leaveGateway->getLeaveAndReplacementTrends($filter);
        $monthly = collect($trendData['monthly_trends'] ?? []);
        $rows = collect($trendData['by_course'] ?? [])->take($filter->limit)->values()->all();

        $summary = [
            'leave' => $trendData['leave_summary'] ?? [],
            'replacement' => $trendData['replacement_summary'] ?? [],
        ];

        $chartData = [
            'labels' => $monthly->pluck('month')->all(),
            'leave_requests' => $monthly->pluck('leave_requests')->all(),
            'replacements' => $monthly->pluck('replacements')->all(),
        ];

        return new AnalyticsReportResult(
            strategyKey: $this->identifier(),
            title: $this->title(),
            summary: $summary,
            rows: $rows,
            chartData: $chartData,
            dataSources: [
                'leave' => (string) ($trendData['source'] ?? 'stub_fixture'),
                'leave_module' => (string) ($trendData['source'] ?? 'stub_fixture'),
            ],
            generatedAt: now()->toIso8601String(),
        );
    }
}
