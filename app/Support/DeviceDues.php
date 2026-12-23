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
        [$balances, $days] = self::owed($devices);

        return $devices->mapWithKeys(fn (Device $device) => [
            $device->id => self::format(min((float) $device->price(), $days[self::day($device)] ?? 0, $balances[$device->customer_id] ?? 0)),
        ]);
    }

    /**
     * The same for all of a customer's devices together. Not their dues added
     * up: with 1 left of two phones' price, either phone alone shows 1.
     *
     * @param  Collection<int, Device>  $devices  with their transaction loaded
     * @return Collection<int, string> amount by customer id
     */
    public static function byCustomer(Collection $devices): Collection
    {
        [$balances, $days] = self::owed($devices);

        return $devices->groupBy('customer_id')->map(fn (Collection $own, int $customerId) => self::format(min(
            $own->groupBy(self::day(...))->map(fn (Collection $sameDay, string $day) => min(
                $sameDay->sum(fn (Device $device) => (float) $device->price()),
                max(0, $days[$day] ?? 0),
            ))->sum(),
            $balances[$customerId] ?? 0,
        )));
    }

    private static function day(Device $device): string
    {
        return $device->customer_id.' '.$device->transaction->occurred_at->format('Y-m-d');
    }

    private static function format(float $amount): string
    {
        return number_format(max(0, $amount), 2, '.', '');
    }

    /**
     * What the devices' customers owe in all, and on each day.
     *
     * @param  Collection<int, Device>  $devices
     * @return array{Collection<int, float>, Collection<string, float>}
     */
    private static function owed(Collection $devices): array
    {
        $customers = $devices->pluck('customer_id')->unique()->values();
        $signed = "SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END)";

        $balances = Transaction::whereIn('customer_id', $customers)
            ->selectRaw("customer_id, {$signed} AS total")
            ->groupBy('customer_id')
            ->toBase()
            ->pluck('total', 'customer_id')
            ->map(fn ($total) => (float) $total);

        $days = Transaction::whereIn('customer_id', $customers)
            ->dailyWork()
            ->counted()
            ->selectRaw("customer_id, DATE(occurred_at) AS day, {$signed} AS total")
            ->groupByRaw('customer_id, DATE(occurred_at)')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($row) => [$row->customer_id.' '.$row->day => (float) $row->total]);

        return [$balances, $days];
    }
}
