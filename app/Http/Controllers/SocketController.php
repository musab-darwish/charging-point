<?php

namespace App\Http\Controllers;

use App\Actions\SaveShopMap;
use App\Http\Requests\ShopMapRequest;
use App\Models\Area;
use App\Models\Device;
use App\Models\PriceItem;
use App\Models\Socket;
use App\Models\Strip;
use App\Support\DeviceDues;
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
        $devices = Device::inShop()->with(['customer', 'transaction', 'socket.strip'])->get();
        $areas = Area::ordered()->with('strips.sockets')->get();

        return view('sockets.index', [
            'areas' => $areas->filter(fn (Area $area) => $area->strips->isNotEmpty()),
            'onSockets' => $devices->whereNotNull('socket_id')->keyBy('socket_id'),
            'waiting' => $devices->whereNull('socket_id')->whereNull('ready_at'),
            'ready' => $devices->whereNotNull('ready_at')->sortBy('ready_at'),
            'pickedUp' => Device::where('picked_up_at', '>=', today())->with(['customer', 'transaction'])->orderByDesc('picked_up_at')->get(),
            'dues' => DeviceDues::for($devices),
            'socketCount' => Socket::count(),
            'priceItems' => PriceItem::active()->ordered()->where('category', 'charging')->get(),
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
            'map' => Area::ordered()->with('strips.sockets')->get()->map(fn (Area $area) => [
                'id' => $area->id,
                'name' => $area->name,
                'strips' => $area->strips->map(fn (Strip $strip) => [
                    'id' => $strip->id,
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
            return back()->withInput()->with('error', 'لا يمكن حذف إبريز عليه جهاز: '.$busy->implode('، ').'. أفرغه أولاً.');
        }

        return redirect()->route('sockets.index')->with('status', 'حُفظ رسم المحل.');
    }
}
