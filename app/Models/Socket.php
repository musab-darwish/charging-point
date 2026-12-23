<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
     * The name written on it: B3, or 7 on a strip with no letter.
     */
    public function label(): string
    {
        return $this->strip->prefix.$this->number;
    }
}
