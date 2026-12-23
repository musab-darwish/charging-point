<?php

namespace App\Http\Controllers;

use App\Actions\SaveShopMap;
use App\Http\Requests\ShopMapRequest;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Device;
use App\Models\PriceItem;
use App\Models\Socket;
use App\Models\Strip;
use App\Support\DeviceDues;
use App\Support\ShopMap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SocketController extends Controller
{
    /**
     * The shop map: every socket where it really is, what is on it, and the
     * devices waiting for a socket or for their owner.
     */
    public function index(): View
    {
        $devices = Device::inShop()->with(['customer', 'transaction'])->get();
        $map = new ShopMap;

        // The same socket everywhere, with its strip and its name's other half at hand.
        $devices->whereNotNull('socket_id')->each(fn (Device $device) => $device->setRelation('socket', $map->sockets->get($device->socket_id)));

        return view('sockets.index', [
            'map' => $map,
            'areas' => $map->areas->filter(fn (Area $area) => $area->strips->isNotEmpty()),
            'onSockets' => $devices->whereNotNull('socket_id')->keyBy('socket_id'),
            'waiting' => $devices->whereNull('socket_id')->whereNull('ready_at'),
            'ready' => $devices->whereNotNull('ready_at')->sortBy('ready_at'),
            'pickedUp' => Device::where('picked_up_at', '>=', today())->with(['customer', 'transaction', 'pickupPayment.reversal'])->orderByDesc('picked_up_at')->get(),
            'dues' => DeviceDues::for($devices),
            'socketCount' => $map->usableCount(),
            'priceItems' => PriceItem::active()->ordered()->where('category', 'charging')->get(),
            'priceGroups' => PriceItem::active()->ordered()->get()->groupBy('category'),
            'walkIn' => Customer::walkIn(),
            'workToken' => (string) Str::uuid(),
            'deviceToken' => (string) Str::uuid(),
            'pickUpToken' => (string) Str::uuid(),
        ]);
    }

    /**
     * Drawing the shop: the owner arranges the strips.
     */
    public function edit(): View
    {
        $busy = Device::whereNotNull('socket_id')->pluck('socket_id')->flip();

        return view('sockets.edit', [
            'grid' => ShopMapRequest::GRID,
            'map' => (new ShopMap)->areas->map(fn (Area $area) => [
                'id' => $area->id,
                'name' => $area->name,
                'strips' => $area->strips->map(fn (Strip $strip) => [
                    'id' => $strip->id,
                    'key' => 's'.$strip->id,
                    'parent' => $strip->parentSocket ? ['strip' => 's'.$strip->parentSocket->strip_id, 'number' => $strip->parentSocket->number] : null,
                    'adapter' => $strip->is_adapter,
                    'prefix' => $strip->prefix,
                    'sockets' => $strip->sockets->map(fn (Socket $socket) => [
                        ...$socket->only(['number', 'col', 'row']),
                        'busy' => $busy->has($socket->id),
                    ]),
                ]),
            ]),
        ]);
    }

    public function update(ShopMapRequest $request, SaveShopMap $save): RedirectResponse
    {
        $busy = $save->handle($request->areas());

        if ($busy->isNotEmpty()) {
            return back()->withInput()->with('error', 'على هذه الأباريز أجهزة: '.$busy->implode('، ').'. أفرغها قبل حذفها أو وصل مشترك بها.');
        }

        return redirect()->route('sockets.index')->with('status', 'حُفظ رسم المحل.');
    }
}
