<?php

namespace App\Http\Controllers;

use App\Actions\AddOneTimeCustomer;
use App\Actions\AssignSockets;
use App\Actions\RecordWork;
use App\Http\Requests\RecordWorkRequest;
use App\Models\Customer;
use App\Models\Socket;
use App\Models\Transaction;
use App\Support\DaySheet;
use App\Support\RepeatGuard;
use App\Support\UnplacedDevices;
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
    public function store(RecordWorkRequest $request, RecordWork $recordWork, AddOneTimeCustomer $addOneTime, AssignSockets $assign): RedirectResponse
    {
        $day = $request->day();
        $socket = $request->socket();
        $placed = false;

        if ($request->alreadyRecorded()) {
            // Sent again after losing the connection: carry on to the sockets as the first time would have.
            $customerId = Transaction::where('form_token', $request->validated('form_token'))->value('customer_id');
            $back = $socket && ! UnplacedDevices::on(new DaySheet($day))->has($customerId)
                ? redirect()->route('sockets.index')
                : WorkDay::redirectBack($day, $request->validated('back_to_customer'));

            return $back->with('status', 'هذا الشغل مسجّل من قبل.')->with('place', $customerId);
        }

        $customer = DB::transaction(function () use ($request, $recordWork, $addOneTime, $assign, $day, $socket, &$placed) {
            $customer = match (true) {
                $request->isOneTime() => $addOneTime->handle($request->validated('one_time_name'), $request->oneTimePhone(), $day),
                default => $request->customer() ?? Customer::create(['name' => $request->validated('new_customer_name')]),
            };

            // The walk-in is many people: the same drink twice is two sales.
            // And a device on a free socket is another device, however alike.
            if (! $customer->wasRecentlyCreated && ! $customer->is_walk_in && ! $request->boolean('confirm_repeat')
                && ! ($socket && $assign->isFree($customer, $socket))) {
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

            // Taken a moment ago? The work stays recorded, and the map asks for another socket.
            $placed = $socket && $assign->handle($customer, [[
                'transaction_id' => $this->firstDevice($customer, $request->validated('form_token')),
                'socket_id' => $socket->id,
                'note' => $request->validated('device_note'),
            ]], $request->user())['placed'] !== [];

            return $customer;
        });

        if (! $customer) {
            return WorkDay::redirectBack($day, $request->validated('back_to_customer'))->with('status', 'هذا الشغل مسجّل من قبل.');
        }

        if ($socket) {
            return $this->afterSocket($request, $customer, $socket, $placed);
        }

        if ($customer->is_walk_in) {
            return WorkDay::redirect($day)->with('status', $this->sold($request->items()));
        }

        return WorkDay::redirectBack($day, $request->validated('back_to_customer'))->with('status', $request->boolean('pay_now')
            ? 'تم تسجيل شغل '.$customer->name.' واصلاً.'
            : 'تم تسجيل شغل '.$customer->name.' على حسابه.')->with('place', $customer->id);
    }

    /**
     * The first thing to charge among the movements this form recorded.
     */
    private function firstDevice(Customer $customer, string $formToken): int
    {
        return $customer->transactions()->debits()
            ->where('category', 'charging')
            ->where('id', '>=', Transaction::where('form_token', $formToken)->value('id'))
            ->orderBy('id')
            ->value('id');
    }

    /**
     * Back to the shop map, or to the day page to choose the sockets still missing.
     */
    private function afterSocket(RecordWorkRequest $request, Customer $customer, Socket $socket, bool $placed): RedirectResponse
    {
        $devices = collect($request->items())->where('category', 'charging')->sum('quantity');
        $choose = WorkDay::redirect($request->day())->with('place', $customer->id);

        if (! $placed) {
            return $choose->with('error', 'سُجّل الشغل، لكن الإبريز '.$socket->label().' لم يعد فارغاً. اختر غيره.');
        }

        $status = 'تم تسجيل شغل '.$customer->name.($request->boolean('pay_now') ? ' واصلاً' : ' على حسابه').'، والجهاز على الإبريز '.$socket->label().'.';

        return $devices > 1
            ? $choose->with('status', $status)
            : redirect()->route('sockets.index')->with('status', $status);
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
