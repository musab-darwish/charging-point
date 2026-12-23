<?php

namespace App\Http\Controllers;

use App\Actions\AddOneTimeCustomer;
use App\Actions\RecordWork;
use App\Http\Requests\RecordWorkRequest;
use App\Models\Customer;
use App\Models\Transaction;
use App\Support\RepeatGuard;
use App\Support\WorkDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class WorkController extends Controller
{
    /**
     * Record a customer's items on the day page, adding the customer first
     * when a new name was typed, or a one-time customer when the walk-in
     * was named for one visit.
     */
    public function store(RecordWorkRequest $request, RecordWork $recordWork, AddOneTimeCustomer $addOneTime): RedirectResponse
    {
        $day = $request->day();

        if ($request->alreadyRecorded()) {
            // Sent again after losing the connection: carry on to the sockets as the first time would have.
            return WorkDay::redirectBack($day, $request->validated('back_to_customer'))->with('status', 'هذا الشغل مسجّل من قبل.')
                ->with('place', Transaction::where('form_token', $request->validated('form_token'))->value('customer_id'));
        }

        $customer = DB::transaction(function () use ($request, $recordWork, $addOneTime, $day) {
            $customer = match (true) {
                $request->isOneTime() => $addOneTime->handle($request->validated('one_time_name'), $request->oneTimePhone(), $day),
                default => $request->customer() ?? Customer::create(['name' => $request->validated('new_customer_name')]),
            };

            // The walk-in is many people: the same drink twice is two sales.
            if (! $customer->wasRecentlyCreated && ! $customer->is_walk_in && ! $request->boolean('confirm_repeat')) {
                RepeatGuard::work($customer, $request->items(), $day, $request->validated('form_token'));
            }

            $recorded = $recordWork->handle(
                $customer,
                $request->items(),
                WorkDay::momentOn($day),
                $request->boolean('pay_now'),
                $request->user(),
                $request->validated('form_token'),
            );

            // The same form arrived twice at once and the other one won: don't
            // leave behind the customer this one added, with nothing on them.
            if (! $recorded) {
                if ($customer->wasRecentlyCreated) {
                    $customer->delete();
                }

                return null;
            }

            return $customer;
        });

        if (! $customer) {
            return WorkDay::redirectBack($day, $request->validated('back_to_customer'))->with('status', 'هذا الشغل مسجّل من قبل.');
        }

        if ($customer->is_walk_in) {
            return WorkDay::redirect($day)->with('status', $this->sold($request->items()));
        }

        return WorkDay::redirectBack($day, $request->validated('back_to_customer'))->with('status', $request->boolean('pay_now')
            ? 'تم تسجيل شغل '.$customer->name.' واصلاً.'
            : 'تم تسجيل شغل '.$customer->name.' على حسابه.')->with('place', $customer->id);
    }

    /**
     * What was just sold and for how much, to check against the cash in hand:
     * «بيع: شراب ×2 + بكيت مي، 3.00 ₪ نقداً.»
     *
     * @param  list<array{description: string, quantity: int, unit_price: string}>  $items
     */
    private function sold(array $items): string
    {
        $names = collect($items)->map(fn (array $item) => $item['description'].($item['quantity'] > 1 ? ' ×'.$item['quantity'] : ''));
        $total = collect($items)->reduce(fn (string $sum, array $item) => bcadd($sum, bcmul($item['unit_price'], (string) $item['quantity'], 2), 2), '0.00');

        return 'بيع: '.$names->implode(' + ').'، '.$total.' ₪ نقداً.';
    }
}
