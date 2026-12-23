<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A power strip: a letter (or none) and its numbered sockets. It may be
 * plugged into a socket of another strip, by its cable or right on it.
 */
#[Fillable(['area_id', 'prefix', 'parent_socket_id', 'is_adapter'])]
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_adapter' => 'boolean'];
    }

    /**
     * What to call it, as the drawing screen does (shop-editor.js).
     */
    public function name(): string
    {
        return match (true) {
            $this->is_adapter => 'مثلث',
            $this->prefix === '' => 'مشترك بدون حرف',
            default => 'المشترك '.$this->prefix,
        };
    }

    /**
     * The socket it takes its power from, when that is on the map.
     *
     * @return BelongsTo<Socket, $this>
     */
    public function parentSocket(): BelongsTo
    {
        return $this->belongsTo(Socket::class, 'parent_socket_id');
    }

    /**
     * @return HasMany<Socket, $this>
     */
    public function sockets(): HasMany
    {
        return $this->hasMany(Socket::class)->orderBy('number');
    }
}
