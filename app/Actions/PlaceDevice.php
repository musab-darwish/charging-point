<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Socket;
use App\Models\Transaction;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Take a device in: record its work on the customer's account, and put it on
 * a socket (or on the waiting list when none is given). Both or neither: a
 * socket taken a moment earlier leaves no charge behind.
 */
class PlaceDevice
{
    public function __construct(private RecordWork $recordWork) {}

    /**
     * @param  Closure(): Customer  $customer  found or added inside the same database transaction
     * @param  array{price_item_id: int|null, category: string, description: string, quantity: int, unit_price: string}  $item
     * @return Device|null null when another device or strip is on that socket
     */
    public function handle(Closure $customer, array $item, ?Socket $socket, ?string $note, bool $payNow, User $user, string $formToken): ?Device
    {
        try {
            return DB::transaction(function () use ($customer, $item, $socket, $note, $payNow, $user, $formToken) {
                if ($socket && ! $socket->lockForDevice()) {
                    return null;
                }

                $owner = $customer();
                $now = now();

                $this->recordWork->handle($owner, [$item], $now, $payNow, $user, $formToken);

                return Device::create([
                    'customer_id' => $owner->id,
                    'transaction_id' => Transaction::where('form_token', $formToken)->sole()->id,
                    'socket_id' => $socket?->id,
                    'note' => $note,
                    'placed_at' => $now,
                    'user_id' => $user->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
