<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Socket;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Say which socket each device of work already recorded went on. Nothing is
 * charged here, and the same choice sent again changes nothing.
 */
class AssignSockets
{
    /**
     * @param  list<array{transaction_id: int, socket_id: int}>  $placements
     * @return array{placed: list<string>, refused: list<string>} socket names; refused ones were taken meanwhile, or their device was already placed
     */
    public function handle(Customer $customer, array $placements, User $user): array
    {
        return DB::transaction(function () use ($customer, $placements, $user) {
            // One at a time per customer, so two phones can't place the same device twice.
            Customer::whereKey($customer->id)->lockForUpdate()->first();

            $result = ['placed' => [], 'refused' => []];

            // Always in the same order, so two people placing at once never wait for each other.
            foreach (collect($placements)->sortBy('socket_id') as $placement) {
                $socket = Socket::with('strip')->find($placement['socket_id']);

                if ($socket) {
                    $result[$this->place($customer, (int) $placement['transaction_id'], $socket, $user) ? 'placed' : 'refused'][] = $socket->label();
                }
            }

            return $result;
        }, attempts: 3);
    }

    private function place(Customer $customer, int $transactionId, Socket $socket, User $user): bool
    {
        $work = Transaction::counted()->where('customer_id', $customer->id)->find($transactionId);

        if (! $work?->isCharging() || ! $socket->lockForDevice()) {
            return false;
        }

        $there = Device::where('socket_id', $socket->id)->lockForUpdate()->first();

        if ($there) {
            return $there->transaction_id === $work->id;
        }

        if (Device::where('transaction_id', $work->id)->lockForUpdate()->get()->count() >= $work->quantity) {
            return false;
        }

        Device::create([
            'customer_id' => $customer->id,
            'transaction_id' => $work->id,
            'socket_id' => $socket->id,
            'placed_at' => $work->occurred_at,
            'user_id' => $user->id,
        ]);

        return true;
    }
}
