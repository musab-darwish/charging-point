<?php

namespace App\Http\Controllers;

use App\Actions\AddOneTimeCustomer;
use App\Actions\AssignSockets;
use App\Actions\HandOverDevice;
use App\Actions\PlaceDevice;
use App\Actions\UndoPickup;
use App\Http\Requests\PlaceDeviceRequest;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Socket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    /**
     * Leave a device to charge, on a socket or waiting for one.
     */
    public function store(PlaceDeviceRequest $request, PlaceDevice $place, AddOneTimeCustomer $addOneTime): RedirectResponse
    {
        if ($request->alreadyPlaced()) {
            return $this->toMap('status', 'هذا الجهاز مسجّل من قبل.');
        }

        $socket = $request->socket();
        $device = $place->handle(
            fn () => $request->findOrAddCustomer($addOneTime),
            $request->item(),
            $socket,
            $request->validated('note'),
            $request->validated('pay_now'),
            $request->user(),
            $request->validated('form_token'),
        );

        if (! $device) {
            return $this->toMap('error', $socket
                ? 'لم يُسجَّل الجهاز: على الإبريز '.$socket->label().' جهاز آخر. اختر إبريزاً فارغاً.'
                : 'لم يُسجَّل الجهاز. أعد المحاولة.');
        }

        return $this->toMap('status', $this->describe($device)
            .($socket ? ' على الإبريز '.$socket->label() : ' ينتظر إبريزاً')
            .($request->validated('pay_now') ? '، واصل.' : '، وسُجّل '.$device->transaction->amount.' ₪ على حسابه.'));
    }

    /**
     * The sockets chosen right after recording work, or later from the
     * customer's card on the day page.
     */
    public function assign(Request $request, Customer $customer, AssignSockets $assign): RedirectResponse
    {
        $request->validate([
            'placements' => ['required', 'array', 'min:1', 'max:99'],
            'placements.*.transaction_id' => ['required', 'integer'],
            'placements.*.socket_id' => ['required', 'integer', 'distinct'],
        ]);

        ['placed' => $placed, 'refused' => $refused] = $assign->handle($customer, $request->input('placements'), $request->user());

        if ($refused) {
            return redirect()->route('day.today')->with('place', $customer->id)
                ->with('error', 'لم يوضع شيء على '.implode('، ', $refused).': الإبريز مشغول الآن، أو حُدّد مكان الجهاز من قبل.');
        }

        return redirect()->route('day.today')->with('status', 'أجهزة '.$customer->name.' على: '.implode('، ', $placed).'.');
    }

    public function move(Request $request, Device $device): RedirectResponse
    {
        $request->validate(['socket_id' => ['required', 'integer', 'exists:sockets,id']]);

        $socket = Socket::with('strip')->findOrFail($request->input('socket_id'));

        return $device->plugInto($socket)
            ? $this->toMap('status', $this->describe($device).' على الإبريز '.$socket->label().'.')
            : $this->toMap('error', 'لم يُنقل الجهاز: الإبريز '.$socket->label().' غير متاح، أو سُلّم الجهاز لصاحبه.');
    }

    public function ready(Device $device): RedirectResponse
    {
        return $device->markReady()
            ? $this->toMap('status', $this->describe($device).' جاهز للاستلام.')
            : $this->toMap('error', 'سُلّم هذا الجهاز من قبل.');
    }

    /**
     * Give it back to its owner, paying for it now when asked.
     */
    public function pickUp(Request $request, Device $device, HandOverDevice $handOver): RedirectResponse
    {
        $request->validate(['form_token' => ['required', 'uuid']]);

        $paid = $handOver->handle($device, $request->boolean('pay_now'), $request->user(), $request->input('form_token'));

        if ($paid === null) {
            // Pressed twice, sent again after losing the connection, or done on another phone: it is done.
            return $this->toMap('status', 'سُلّم هذا الجهاز من قبل، ولم يُسجَّل شيء جديد.');
        }

        return $this->toMap('status', 'سُلّم '.$this->describe($device).(bccomp($paid, '0', 2) > 0 ? '، ودفع '.$paid.' ₪.' : '.'));
    }

    /**
     * Undo a pickup pressed by mistake, with the cash recorded for it.
     */
    public function putBack(Request $request, Device $device, UndoPickup $undo): RedirectResponse
    {
        $cancelled = $undo->handle($device, $request->user());

        return $cancelled === null
            ? $this->toMap('error', 'هذا الجهاز موجود في المحل.')
            : $this->toMap('status', 'عاد '.$this->describe($device).' إلى «جاهز للاستلام»'.(bccomp($cancelled, '0', 2) > 0 ? '، وأُلغيت دفعته '.$cancelled.' ₪.' : '.'));
    }

    /**
     * "بطارية باسم محمد النجار".
     */
    private function describe(Device $device): string
    {
        return $device->label().' باسم '.$device->customer->name;
    }

    private function toMap(string $kind, string $message): RedirectResponse
    {
        return redirect()->route('sockets.index')->with($kind, $message);
    }
}
