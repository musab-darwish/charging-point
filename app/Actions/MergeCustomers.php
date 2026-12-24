<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\CustomerMerge;
use App\Models\Device;
use App\Models\FreezeItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One person written under two names: everything recorded under the wrong one
 * moves to the right one, and the wrong name goes away. Amounts, dates and who
 * recorded them stay as they were, so the balance afterwards is simply the two
 * added together. customer_merges keeps what was moved.
 */
class MergeCustomers
{
    private const MOVES = [
        'transactions' => Transaction::class,
        'freeze_items' => FreezeItem::class,
        'devices' => Device::class,
    ];

    /**
     * @return bool false when they can't be merged (the same customer, the
     *              walk-in, or one of them is gone meanwhile)
     */
    public function handle(Customer $wrong, Customer $right, User $user): bool
    {
        return DB::transaction(function () use ($wrong, $right, $user) {
            // Hold both, always in the same order: nothing can be recorded for either meanwhile.
            $held = Customer::whereKey([$wrong->id, $right->id])->regular()->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($held->count() < 2) {
                return false;
            }

            [$from, $into] = [$held[$wrong->id], $held[$right->id]];
            $moved = [];

            foreach (self::MOVES as $table => $model) {
                $moved[$table] = $model::where('customer_id', $from->id)->orderBy('id')->pluck('id')->all();
                // toBase: the rows themselves didn't change, so neither does their updated_at.
                $model::where('customer_id', $from->id)->toBase()->update(['customer_id' => $into->id]);
            }

            // Names merged into the wrong one before follow it.
            CustomerMerge::where('customer_id', $from->id)->toBase()->update(['customer_id' => $into->id]);

            $into->merges()->create([
                'old_id' => $from->id,
                'name' => $from->name,
                'phone' => $from->phone,
                'notes' => $from->notes,
                'is_one_time' => $from->is_one_time,
                'moved' => $moved,
                'user_id' => $user->id,
            ]);

            $into->forceFill([
                'phone' => $into->phone ?? $from->phone,
                'notes' => $into->notes ?? $from->notes,
                // A regular customer stays one, whichever name is kept.
                'is_one_time' => $into->is_one_time && $from->is_one_time,
            ])->save();

            $from->delete();

            return true;
        });
    }
}
