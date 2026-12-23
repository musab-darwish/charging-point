<?php

namespace App\Support;

use App\Models\Device;
use App\Models\Transaction;
use Illuminate\Support\Collection;

/**
 * What is still to be paid for each device: its price, but never more than
 * what its day still lacks (it may have been paid when it was left), nor
 * more than the customer owes in all (it may have been paid on a later day).
 */
final class DeviceDues
{
    /**
     * @param  Collection<int, Device>  $devices  with their transaction loaded
     * @return Collection<int, string> amount by device id, "0.00" when paid
     */
    public static function for(Collection $devices): Collection
    {
        $customers = $devices->pluck('customer_id')->unique()->values();
        $signed = "SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END)";

        $balances = Transaction::whereIn('customer_id', $customers)
            ->selectRaw("customer_id, {$signed} AS total")
            ->groupBy('customer_id')
            ->toBase()
            ->pluck('total', 'customer_id');

        $days = Transaction::whereIn('customer_id', $customers)
            ->dailyWork()
            ->counted()
            ->selectRaw("customer_id, DATE(occurred_at) AS day, {$signed} AS total")
            ->groupByRaw('customer_id, DATE(occurred_at)')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($row) => [$row->customer_id.' '.$row->day => $row->total]);

        return $devices->mapWithKeys(function (Device $device) use ($balances, $days) {
            $day = $device->customer_id.' '.$device->transaction->occurred_at->format('Y-m-d');
            $due = min((float) $device->transaction->amount, (float) ($days[$day] ?? 0), (float) ($balances[$device->customer_id] ?? 0));

            return [$device->id => number_format(max(0, $due), 2, '.', '')];
        });
    }
}
