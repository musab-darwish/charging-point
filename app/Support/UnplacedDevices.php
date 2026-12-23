<?php

namespace App\Support;

use App\Models\Device;
use App\Models\Transaction;
use Illuminate\Support\Collection;

/**
 * Charging work of a day whose devices nobody put on the map yet, one entry
 * per device: «جوال ×3» with one on B1 leaves two.
 */
final class UnplacedDevices
{
    /**
     * @return Collection<int, Collection<int, array{transaction: int, label: string}>> by customer id
     */
    public static function on(DaySheet $sheet): Collection
    {
        // The walk-in has no name to call when a device is ready.
        $rows = $sheet->rows->reject(fn (DayRow $row) => $row->customer->is_walk_in);
        $work = $rows->flatMap(fn (DayRow $row) => $row->items->filter->isCharging());

        $placed = Device::whereIn('transaction_id', $work->pluck('id'))
            ->selectRaw('transaction_id, COUNT(*) AS total')
            ->groupBy('transaction_id')
            ->toBase()
            ->pluck('total', 'transaction_id');

        return $work
            ->flatMap(fn (Transaction $item) => array_fill(0, max(0, $item->quantity - ($placed[$item->id] ?? 0)), $item))
            ->groupBy('customer_id')
            ->map(fn (Collection $items) => $items->map(fn (Transaction $item) => ['transaction' => $item->id, 'label' => $item->description])->values());
    }
}
