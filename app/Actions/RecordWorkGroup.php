<?php

namespace App\Actions;

use App\Exceptions\PossibleRepeat;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use App\Support\RepeatGuard;
use App\Support\WorkDay;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Record the work of several customers together: all of it or none. The first
 * one carries the form's own token, so the same form arriving again does
 * nothing; the others get tokens made from it.
 */
class RecordWorkGroup
{
    public function __construct(private RecordWork $recordWork) {}

    /**
     * @param  list<array{customer_id: int|null, new_customer_name: string|null, pay_now: bool, items: list<array{price_item_id: int|null, category: string, description: string, quantity: int, unit_price: string}>}>  $orders
     * @return bool false when this form was already recorded
     *
     * @throws PossibleRepeat when some of it was recorded moments ago, naming everyone it was for
     */
    public function handle(array $orders, CarbonInterface $day, User $user, string $formToken, bool $repeatConfirmed): bool
    {
        return DB::transaction(function () use ($orders, $day, $user, $formToken, $repeatConfirmed) {
            // Held in one order, so two groups with the same customers wait for each other instead of colliding.
            $customers = Customer::whereKey(array_filter(array_column($orders, 'customer_id')))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            // Read with a lock, to see what was saved while waiting.
            if (Transaction::where('form_token', $formToken)->sharedLock()->first()) {
                return false;
            }

            if (! $repeatConfirmed) {
                $this->checkRepeats($orders, $customers->all(), $day, $formToken);
            }

            $at = WorkDay::momentOn($day);

            foreach ($orders as $index => $order) {
                $this->recordWork->handle(
                    $customers->get($order['customer_id']) ?? Customer::firstOrCreate(['name' => $order['new_customer_name']]),
                    $order['items'],
                    $at,
                    $order['pay_now'],
                    $user,
                    $index === 0 ? $formToken : Uuid::uuid5($formToken, (string) $index)->toString(),
                );
            }

            return true;
        });
    }

    /**
     * Before anything is recorded, so one customer said twice isn't taken for a repeat.
     *
     * @param  array<int, Customer>  $customers
     */
    private function checkRepeats(array $orders, array $customers, CarbonInterface $day, string $formToken): void
    {
        $repeats = [];

        foreach ($orders as $order) {
            $customer = $customers[$order['customer_id']] ?? null;

            // The walk-in is many people: the same drink twice is two sales.
            if (! $customer || $customer->is_walk_in) {
                continue;
            }

            try {
                RepeatGuard::work($customer, $order['items'], $day, $formToken);
            } catch (PossibleRepeat $repeat) {
                $repeats[] = $repeat->getMessage();
            }
        }

        if ($repeats !== []) {
            throw new PossibleRepeat(implode("\n", array_unique($repeats)));
        }
    }
}
