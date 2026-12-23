<?php

namespace App\Support;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the point worked and collected over a week or a month. It counts what
 * the day pages count: no cancelled movements (nor their cancellations), and
 * no balances moved over from the debt notebook.
 */
final class Report
{
    /** The period's items added up. */
    public readonly string $work;

    /** The period's payments added up, for new work and old debts alike. */
    public readonly string $paid;

    public readonly string $cash;

    public readonly string $transfers;

    /** The part of the transfers the owner has not seen arrive yet. */
    public readonly string $awaiting;

    /** Work minus payments: positive when debts grew, negative when they shrank. */
    public readonly string $debtChange;

    public readonly ExpenseTotals $expenses;

    /** Work minus the running costs, what customers still owe included. */
    public readonly string $profit;

    /** Payments minus everything spent, equipment included: the money really left. */
    public readonly string $inHand;

    /** The same totals for the period it is compared with. */
    public readonly string $workBefore;

    public readonly string $paidBefore;

    /** @var Collection<int, ReportDay> every day of the period, quiet ones included */
    public readonly Collection $days;

    /** @var Collection<string, string> amount worked per category, highest first */
    public readonly Collection $categories;

    public function __construct(public readonly ReportPeriod $period)
    {
        $this->days = $this->dailyTotals();
        $this->work = $this->sum($this->days->pluck('work'));
        $this->paid = $this->sum($this->days->pluck('paid'));
        $this->debtChange = bcsub($this->work, $this->paid, 2);

        $this->expenses = new ExpenseTotals($period);
        $this->profit = bcsub($this->work, $this->expenses->running, 2);
        $this->inHand = bcsub($this->paid, $this->expenses->total, 2);

        $methods = $this->totals($this->movements($period)->credits(), 'method');
        $this->cash = $methods->get(Transaction::CASH, '0.00');
        $this->transfers = $methods->get(Transaction::TRANSFER, '0.00');
        $this->awaiting = self::money($this->movements($period)->awaitingConfirmation()->sum('amount'));

        $this->categories = $this->totals($this->movements($period)->debits(), 'category')
            ->sort(fn (string $a, string $b) => bccomp($b, $a, 2));

        $before = $this->totals($this->movements($period->comparison()), 'type');
        $this->workBefore = $before->get(Transaction::DEBIT, '0.00');
        $this->paidBefore = $before->get(Transaction::CREDIT, '0.00');
    }

    /**
     * The price items that brought in the most, highest first. Each row has:
     * price_item_id, times (quantities added up) and total (amounts added up).
     *
     * @return Collection<int, object{price_item_id: int, times: int|string, total: string|float}>
     */
    public function topItems(int $limit = 5): Collection
    {
        return $this->movements($this->period)
            ->debits()
            ->whereNotNull('price_item_id')
            ->select('price_item_id')
            ->selectRaw('SUM(quantity) AS times, SUM(amount) AS total')
            ->groupBy('price_item_id')
            ->orderByDesc('total')
            ->orderBy('price_item_id')
            ->limit($limit)
            ->toBase()
            ->get();
    }

    /**
     * The top of the daily chart: a round number just above the busiest day,
     * easy to halve.
     */
    public function chartTop(): int
    {
        $highest = (float) $this->days->flatMap(fn (ReportDay $day) => [$day->work, $day->paid])->max();
        $step = 10 ** max(0, (int) floor(log10(max($highest, 1))));

        foreach ([1, 2, 4, 6, 8, 10] as $times) {
            if ($highest <= $times * $step) {
                return max(2, $times * $step);
            }
        }

        return 10 * $step;
    }

    /**
     * The movements that count in a period.
     *
     * @return Builder<Transaction>
     */
    private function movements(ReportPeriod $period): Builder
    {
        return Transaction::query()
            ->dailyWork()
            ->counted()
            ->whereBetween('occurred_at', [$period->start, $period->end]);
    }

    /**
     * @return Collection<int, ReportDay>
     */
    private function dailyTotals(): Collection
    {
        $totals = $this->movements($this->period)
            ->selectRaw('DATE(occurred_at) AS day, type, SUM(amount) AS total')
            ->groupByRaw('DATE(occurred_at), type')
            ->toBase()
            ->get()
            ->groupBy('day')
            ->map(fn (Collection $rows) => $rows->pluck('total', 'type'));

        return $this->period->days()->map(function ($day) use ($totals) {
            $total = $totals->get($day->format('Y-m-d'), collect());

            return new ReportDay(
                day: $day,
                work: self::money($total->get(Transaction::DEBIT, 0)),
                paid: self::money($total->get(Transaction::CREDIT, 0)),
            );
        });
    }

    /**
     * The amounts added up for each value of a column.
     *
     * @param  Builder<Transaction>  $movements
     * @return Collection<string, string>
     */
    private function totals(Builder $movements, string $column): Collection
    {
        return $movements
            ->select($column)
            ->selectRaw('SUM(amount) AS total')
            ->groupBy($column)
            ->toBase()
            ->pluck('total', $column)
            ->map(self::money(...));
    }

    /**
     * @param  Collection<int, string>  $amounts
     */
    private function sum(Collection $amounts): string
    {
        return $amounts->reduce(fn (string $sum, string $amount) => bcadd($sum, $amount, 2), '0.00');
    }

    private static function money(string|int|float $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
