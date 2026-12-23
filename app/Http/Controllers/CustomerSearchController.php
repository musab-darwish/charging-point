<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerSearchController extends Controller
{
    /**
     * Customers for the day page's picker, with their balance. With no
     * search term, the customers seen most recently come first. A one-time
     * customer only comes up for a week after they were last seen, or by
     * their exact name or phone. The customer who has exactly the typed name
     * comes first and is marked, so the picker doesn't offer to add it again.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $term = $request->string('q')->squish()->toString();

        $customers = Customer::query()
            ->select('customers.*')
            ->selectRaw('CASE WHEN name = ? THEN 1 ELSE 0 END AS is_exact', [$term])
            ->pickable($term)
            ->search($term)
            ->withMax('transactions', 'occurred_at')
            ->when($term === '', fn ($query) => $query->orderByDesc('transactions_max_occurred_at'))
            ->orderByDesc('is_exact')
            ->orderBy('name')
            ->limit(8)
            ->get();

        return response()->json($customers->map(fn (Customer $customer) => [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone_display,
            'balance' => $customer->balance(),
            'oneTime' => $customer->is_one_time,
            'lastSeen' => $customer->transactions_max_occurred_at ? CarbonImmutable::parse($customer->transactions_max_occurred_at)->format('j-n-Y') : null,
            'exact' => (bool) $customer->is_exact,
        ]));
    }
}
