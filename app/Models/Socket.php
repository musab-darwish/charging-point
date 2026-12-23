<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One socket, in its cell of the area's grid.
 */
#[Fillable(['strip_id', 'number', 'col', 'row'])]
class Socket extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'col' => 'integer',
            'row' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Strip, $this>
     */
    public function strip(): BelongsTo
    {
        return $this->belongsTo(Strip::class);
    }

    /**
     * What is plugged in now.
     *
     * @return HasOne<Device, $this>
     */
    public function device(): HasOne
    {
        return $this->hasOne(Device::class);
    }

    /**
     * The strips plugged into it, if any.
     *
     * @return HasMany<Strip, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Strip::class, 'parent_socket_id');
    }

    /**
     * Whether it feeds other strips, so no device goes on it.
     */
    public function isLink(): bool
    {
        return $this->branches->isNotEmpty();
    }

    /**
     * The name written on it: B3, 7 on a strip with no letter, or 15-2 on an
     * adapter sitting on socket 15.
     */
    public function label(): string
    {
        return $this->strip->is_adapter
            ? $this->strip->parentSocket->label().'-'.$this->number
            : $this->strip->prefix.$this->number;
    }

    /**
     * Inside a database transaction: hold the socket, and say whether a device
     * may go on it. SaveShopMap holds the sockets too, so none becomes a link
     * at the same moment.
     */
    public function lockForDevice(): bool
    {
        return static::whereKey($this->id)->lockForUpdate()->first() !== null
            && Strip::where('parent_socket_id', $this->id)->lockForUpdate()->first() === null;
    }
}
