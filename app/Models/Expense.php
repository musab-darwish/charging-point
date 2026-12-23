<?php

namespace App\Models;

use App\Support\ReportPeriod;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something the point paid for.
 */
#[Fillable(['category', 'amount', 'spent_on', 'note', 'form_token', 'user_id'])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    /** Bought once and used for years, so it is not taken off one month's profit. */
    public const EQUIPMENT = 'equipment';

    /** The kinds of expense, with their Arabic names, in display order. */
    public const CATEGORIES = [
        'power' => 'الكهرباء والاشتراك',
        'supplies' => 'المشروبات والبضاعة',
        'maintenance' => 'الصيانة',
        'wages' => 'الأجور',
        'internet' => 'الإنترنت',
        self::EQUIPMENT => 'المعدات',
        'other' => 'أخرى',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'spent_on' => 'immutable_date',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Who recorded it.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Expenses that still count.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeDuring(Builder $query, ReportPeriod $period): void
    {
        $query->whereBetween('spent_on', [$period->start, $period->end]);
    }

    public function categoryName(): string
    {
        return self::CATEGORIES[$this->category];
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Cancel an expense entered by mistake. It stays listed, crossed out.
     *
     * @return bool false when it was already cancelled; the first reason stays
     */
    public function cancel(string $reason, User $user): bool
    {
        // The condition is part of the update, so two cancellations at once can't both win.
        return static::whereKey($this->id)->counted()->update([
            'cancelled_at' => now(),
            'cancelled_by' => $user->id,
            'cancel_reason' => $reason,
        ]) === 1;
    }
}
