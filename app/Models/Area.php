<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A part of the shop drawn on its own: a floor, a shelf, a glass cabinet.
 */
#[Fillable(['name', 'sort_order'])]
class Area extends Model
{
    /**
     * @return HasMany<Strip, $this>
     */
    public function strips(): HasMany
    {
        return $this->hasMany(Strip::class)->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
