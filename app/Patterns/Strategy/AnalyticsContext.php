<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Strategy Pattern Context class managing strategy registration, dynamic runtime
 *              switching, and execution across TurnUpRate, LowAttendanceRisk, and LeaveReplacementTrend strategies.
 */

namespace App\Patterns\Strategy;

use App\Patterns\Strategy\Contracts\AnalyticsReportStrategy;
use App\Patterns\Strategy\DTO\AnalyticsFilter;
use App\Patterns\Strategy\DTO\AnalyticsReportResult;
use InvalidArgumentException;

class AnalyticsContext
{
    /**
     * @var array<string, AnalyticsReportStrategy>
     */
    private array $strategies = [];

    private ?AnalyticsReportStrategy $activeStrategy = null;

    /**
     * @param  iterable<int, AnalyticsReportStrategy>  $strategies
     */
    public function __construct(iterable $strategies = [])
    {
        foreach ($strategies as $strategy) {
            $this->registerStrategy($strategy);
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

        foreach ($this->strategies as $key => $strategy) {
            $results[$key] = $strategy->calculate($filter);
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
