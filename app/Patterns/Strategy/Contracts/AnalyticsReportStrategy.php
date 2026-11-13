<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Strategy Pattern interface defining the common contract for all academic analytics calculations.
 */

namespace App\Patterns\Strategy\Contracts;

use App\Patterns\Strategy\DTO\AnalyticsFilter;
use App\Patterns\Strategy\DTO\AnalyticsReportResult;

interface AnalyticsReportStrategy
{
    public function identifier(): string;

    public function title(): string;

    public function calculate(AnalyticsFilter $filter): AnalyticsReportResult;
}
