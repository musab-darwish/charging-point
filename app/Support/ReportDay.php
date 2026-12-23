<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * One day of a report: what was worked and what was paid.
 */
final class ReportDay
{
    public function __construct(
        public readonly CarbonImmutable $day,
        public readonly string $work,
        public readonly string $paid,
    ) {}

    /**
     * How tall an amount's bar is, as a percentage of the chart.
     */
    public static function height(string $amount, float $top): float
    {
        return $top > 0 ? round((float) $amount / $top * 100, 2) : 0;
    }
}
