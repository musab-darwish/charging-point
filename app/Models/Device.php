<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A device a customer left to charge. It waits for a socket, charges on one,
 * waits ready for its owner, then is picked up. Its work is an ordinary
 * debit, recorded when it was left; none of these steps touches the balance.
 */
#[Fillable(['customer_id', 'transaction_id', 'socket_id', 'note', 'placed_at', 'user_id'])]
class Device extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'placed_at' => 'immutable_datetime',
            'ready_at' => 'immutable_datetime',
            'picked_up_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The debit it was charged for.
     *
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * The cash recorded when it was handed over, if any.
     *
     * @return BelongsTo<Transaction, $this>
     */
    public function pickupPayment(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'pickup_payment_id');
    }

    /**
     * @return BelongsTo<Socket, $this>
     */
    public function socket(): BelongsTo
    {
        return $this->belongsTo(Socket::class);
    }

    /**
     * Still in the shop, the longest there first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInShop(Builder $query): void
    {
        $query->whereNull('picked_up_at')->orderBy('placed_at')->orderBy('id');
    }

    /**
     * "بطارية (سوداء كبيرة)".
     */
    public function label(): string
    {
        return $this->transaction->description.($this->note ? " ({$this->note})" : '');
    }

    /**
     * What it was charged: its share, when several were recorded together.
     */
    public function price(): string
    {
        return $this->transaction->unit_price ?? $this->transaction->amount;
    }

    /**
     * Plug it into a socket, from another one or from a list.
     *
     * @return bool false when another device or strip is on that socket, or this one is gone
     */
    public function plugInto(Socket $socket): bool
    {
        try {
            return DB::transaction(fn () => $socket->lockForDevice()
                && $this->whileInShop(['socket_id' => $socket->id, 'ready_at' => null]));
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * Done charging: unplug it, so the socket is free, and keep it for its owner.
     */
    public function markReady(): bool
    {
        return $this->whileInShop(['socket_id' => null, 'ready_at' => now()]);
    }

    /**
     * Its owner took it.
     */
    public function pickUp(User $user): bool
    {
        return $this->whileInShop(['socket_id' => null, 'picked_up_at' => now(), 'picked_up_by' => $user->id]);
    }

    /**
     * Undo a pickup pressed by mistake: it waits ready again. Its old socket
     * may have been taken since. App\Actions\UndoPickup cancels its payment too.
     */
    public function putBack(): bool
    {
        return static::whereKey($this->id)->whereNotNull('picked_up_at')->update([
            'picked_up_at' => null,
            'picked_up_by' => null,
            'pickup_payment_id' => null,
            'ready_at' => $this->ready_at ?? now(),
        ]) === 1;
    }

    /**
     * Change it only if nobody handed it over in the meantime.
     *
     * @param  array<string, mixed>  $changes
     */
    private function whileInShop(array $changes): bool
    {
        $changed = static::whereKey($this->id)->whereNull('picked_up_at')->update($changes) === 1;

        $this->refresh();

        return $changed;
    }
}
