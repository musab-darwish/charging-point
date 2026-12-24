<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Customers found by name, phone or notes, best first. When few have what was
 * typed, those with a name close to it come too, kept apart so a page can say so.
 */
final readonly class CustomerSearch
{
    /** With this many real matches, close names would only be in the way. */
    private const ENOUGH = 3;

    private const MOST_CLOSE = 8;

    /**
     * @param  Collection<int, Customer>  $matches
     * @param  Collection<int, Customer>  $close
     */
    private function __construct(public Collection $matches, public Collection $close) {}

    /**
     * @param  Builder<Customer>  $customers  who to look among; its order is kept between equals
     */
    public static function among(Builder $customers, string $typed): self
    {
        if (NameSearch::normalize($typed) === '') {
            return new self($customers->get()->toBase(), collect());
        }

        // Names are compared here, not in SQL: the point has hundreds of customers, and SQL can't forgive a letter.
        $ranked = $customers->get()->toBase()
            ->map(fn (Customer $customer) => ['customer' => $customer, 'rank' => self::rank($customer, $typed)])
            ->whereNotNull('rank')
            ->sortBy('rank');

        [$matches, $close] = $ranked->partition(fn (array $found) => $found['rank'] < NameSearch::CLOSE);

        // One shared word only matters when no name is a slip of the finger away.
        if ($close->contains(fn (array $found) => $found['rank'] < NameSearch::RELATED)) {
            $close = $close->where('rank', '<', NameSearch::RELATED);
        }

        return new self(
            $matches->pluck('customer')->values(),
            $matches->count() < self::ENOUGH ? $close->pluck('customer')->take(self::MOST_CLOSE)->values() : collect(),
        );
    }

    private static function rank(Customer $customer, string $typed): ?int
    {
        // The name as the database compares it when saving (see CustomerSearchController).
        if ($customer->is_exact) {
            return -1;
        }

        $rank = NameSearch::rank($customer->name, $typed);

        if ($rank !== null && $rank < NameSearch::CLOSE) {
            return $rank;
        }

        $digits = NameSearch::phoneDigits($typed);

        if ($digits !== null && $digits !== '' && str_contains((string) $customer->phone, $digits)) {
            return 4;
        }

        return str_contains(NameSearch::normalize($customer->notes), NameSearch::normalize($typed)) ? 5 : $rank;
    }
}
