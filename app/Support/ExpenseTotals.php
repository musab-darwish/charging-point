<?php

namespace App\Support;

use App\Models\Expense;
use Illuminate\Support\Collection;

/**
 * A period's expenses added up, cancelled ones left out.
 */
final class ExpenseTotals
{
    /** @var Collection<string, string> amount spent per category, highest first */
    public readonly Collection $categories;

    /** Everything that was spent. */
    public readonly string $total;

    /** The part spent on equipment, which serves for years. */
    public readonly string $equipment;

    /** The rest: what running the point cost. */
    public readonly string $running;

    public function __construct(ReportPeriod $period)
    {
        $this->categories = Expense::counted()
            ->during($period)
            ->select('category')
            ->selectRaw('SUM(amount) AS total')
            ->groupBy('category')
            ->toBase()
            ->pluck('total', 'category')
            ->map(fn ($total) => number_format((float) $total, 2, '.', ''))
            ->sort(fn (string $a, string $b) => bccomp($b, $a, 2));

        $this->total = $this->categories->reduce(fn (string $sum, string $amount) => bcadd($sum, $amount, 2), '0.00');
        $this->equipment = $this->categories->get(Expense::EQUIPMENT, '0.00');
        $this->running = bcsub($this->total, $this->equipment, 2);
    }
}
