<?php

namespace App\Http\Controllers;

use App\Actions\MergeCustomers;
use App\Models\Customer;
use App\Support\CustomerSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Merging a customer written under a wrong name into the right one.
 */
class CustomerMergeController extends Controller
{
    /**
     * Choose who they really are, and see what will happen.
     */
    public function create(Customer $customer): View
    {
        abort_if($customer->is_walk_in, 404);

        $found = CustomerSearch::among(Customer::regular()->whereKeyNot($customer->id)->orderBy('name'), $customer->name);

        return view('customers.merge', [
            'customer' => $customer,
            'balance' => $customer->balance(),
            'movements' => $customer->transactions()->count(),
            'freezerItems' => $customer->freezeItems()->count(),
            'likely' => $found->matches->concat($found->close)->take(3),
        ]);
    }

    /**
     * Merge them, and open the customer who is left.
     */
    public function store(Request $request, Customer $customer, MergeCustomers $merge): RedirectResponse
    {
        abort_if($customer->is_walk_in, 404);

        $right = Customer::findOrFail($request->validate(
            ['into_id' => ['required', 'integer', Rule::notIn([$customer->id]), Rule::exists('customers', 'id')->where('is_walk_in', false)]],
            [
                'into_id.required' => 'اختر الزبون الصحيح أولاً.',
                'into_id.not_in' => 'لا يمكن دمج الزبون مع نفسه.',
                '*' => 'هذا الزبون لم يعد موجوداً. اختر الزبون الصحيح من جديد.',
            ],
        )['into_id']);

        if (! $merge->handle($customer, $right, $request->user())) {
            return back()->with('error', 'تعذّر الدمج لأن أحد الزبونين تغيّر قبل قليل. حدّث الصفحة وحاول من جديد.');
        }

        return redirect()->route('customers.show', $right)
            ->with('status', 'دُمج «'.$customer->name.'» مع '.$right->name.'، وانتقل كل ما كان مسجّلاً عليه.');
    }
}
