<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Strategy Pattern Context class managing strategy registration, dynamic runtime
 *              switching, and execution across TurnUpRate, LowAttendanceRisk, and LeaveReplacementTrend strategies.
 */

namespace App\Services\Analytics;

use App\Contracts\Analytics\AnalyticsReportStrategy;
use App\DTOs\AnalyticsFilter;
use App\DTOs\AnalyticsReportResult;
use InvalidArgumentException;

class AnalyticsContext
{
    /**
     * @var array<string, AnalyticsReportStrategy>
     */
    private array $strategies = [];

    private ?AnalyticsReportStrategy $activeStrategy = null;

    /** @var array<int, object> */
    private array $batchCacheable = [];

    /**
     * @param  iterable<int, AnalyticsReportStrategy>  $strategies
     * @param  iterable<int, object>  $batchCacheable
     */
    public function __construct(iterable $strategies = [], iterable $batchCacheable = [])
    {
        foreach ($strategies as $strategy) {
            $this->registerStrategy($strategy);
        }
        foreach ($batchCacheable as $service) {
            $this->batchCacheable[] = $service;
        }
    }

    public function registerStrategy(AnalyticsReportStrategy $strategy): void
    {
        $this->strategies[$strategy->identifier()] = $strategy;

        if ($this->activeStrategy === null) {
            $this->activeStrategy = $strategy;
        }
    }

    public function setStrategy(AnalyticsReportStrategy $strategy): void
    {
        $this->strategies[$strategy->identifier()] = $strategy;
        $this->activeStrategy = $strategy;
    }

    public function useStrategy(string $identifier): self
    {
        if (! isset($this->strategies[$identifier])) {
            throw new InvalidArgumentException("Unsupported analytics strategy: {$identifier}");
        }

        $this->activeStrategy = $this->strategies[$identifier];

        return $this;
    }

    public function execute(AnalyticsFilter $filter): AnalyticsReportResult
    {
        if ($this->activeStrategy === null) {
            throw new InvalidArgumentException('No analytics strategy has been configured.');
        }

        return $this->activeStrategy->calculate($filter);
    }

    /**
     * @return array<string, AnalyticsReportResult>
     */
    public function executeAll(AnalyticsFilter $filter): array
    {
        $results = [];

        foreach ($this->batchCacheable as $service) {
            if (method_exists($service, 'beginBatchCache')) {
                $service->beginBatchCache();
            }
        }

        try {
            foreach ($this->strategies as $key => $strategy) {
                $results[$key] = $strategy->calculate($filter);
            }
        } finally {
            foreach ($this->batchCacheable as $service) {
                if (method_exists($service, 'endBatchCache')) {
                    $service->endBatchCache();
                }
            }
        }

        return $results;
    }

    /**
     * @return array<int, string>
     */
    public function availableIdentifiers(): array
    {
        return array_keys($this->strategies);
    }
}
