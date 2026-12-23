<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A power strip: a letter (or none) and its numbered sockets.
 */
#[Fillable(['area_id', 'prefix'])]
class Strip extends Model
{
    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return HasMany<Socket, $this>
     */
    public function sockets(): HasMany
    {
        return $this->hasMany(Socket::class)->orderBy('number');
    }
}
