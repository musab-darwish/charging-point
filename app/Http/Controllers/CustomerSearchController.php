<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Support\CustomerSearch;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerSearchController extends Controller
{
    /** How many the picker shows. */
    private const MOST = 8;

    /**
     * Customers for the day page's picker, with their balance. With no
     * search term, the customers seen most recently come first. A one-time
     * customer only comes up for a week after they were last seen, or by
     * their exact name or phone. The customer who has exactly the typed name
     * comes first and is marked, so the picker doesn't offer to add it again.
     * Names only close to the typed one come last and are marked too.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $term = $request->string('q')->squish()->toString();

        $customers = Customer::query()
            ->select('customers.*')
            ->selectRaw('CASE WHEN name = ? THEN 1 ELSE 0 END AS is_exact', [$term])
            ->pickable($term)
            ->withMax('transactions', 'occurred_at')
            ->when($term === '', fn ($query) => $query->orderByDesc('transactions_max_occurred_at'))
            ->orderBy('name');

        // Merging someone into another customer: not into themselves.
        if ($request->filled('without')) {
            $customers->whereKeyNot($request->integer('without'));
        }

        $found = CustomerSearch::among($term === '' ? $customers->limit(self::MOST) : $customers, $term);

        return response()->json($found->matches->concat($found->close)->take(self::MOST)->map(fn (Customer $customer, int $index) => [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone_display,
            'balance' => $customer->balance(),
            'oneTime' => $customer->is_one_time,
            'lastSeen' => $customer->transactions_max_occurred_at ? CarbonImmutable::parse($customer->transactions_max_occurred_at)->format('j-n-Y') : null,
            'exact' => (bool) $customer->is_exact,
            // Not what was typed, only near it.
            'close' => $index >= $found->matches->count(),
        ]));
    }
}
