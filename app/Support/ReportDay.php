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
}
