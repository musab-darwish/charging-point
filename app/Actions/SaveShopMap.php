<?php

namespace App\Actions;

use App\Models\Area;
use App\Models\Device;
use App\Models\Socket;
use App\Models\Strip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Save the shop as the owner drew it: the whole drawing at once. What is in
 * it is added or moved, what is no longer in it is removed. Sockets keep
 * their identity, so moving one takes its device along.
 */
class SaveShopMap
{
    /**
     * @param  list<array{id: int|null, name: string, strips: list<array{id: int|null, prefix: string, sockets: list<array{number: int, col: int, row: int}>}>}>  $areas
     * @return Collection<int, string> labels of removed sockets that still hold a device; when any, nothing is saved
     */
    public function handle(array $areas): Collection
    {
        return DB::transaction(function () use ($areas) {
            // Locked, so nothing is plugged into a socket while it is being removed.
            $sockets = Socket::with('strip')->lockForUpdate()->get();
            $drawn = collect($areas)->flatMap(fn (array $area) => $area['strips'])->whereNotNull('id')->keyBy('id');

            $removed = $sockets->reject(fn (Socket $socket) => $drawn->has($socket->strip_id)
                && collect($drawn[$socket->strip_id]['sockets'])->contains('number', $socket->number));

            $busy = Device::whereIn('socket_id', $removed->pluck('id'))->pluck('socket_id');

            if ($busy->isNotEmpty()) {
                return $removed->whereIn('id', $busy)->map(fn (Socket $socket) => $socket->label())->values();
            }

            Socket::whereKey($removed->pluck('id'))->delete();

            $keptAreas = [];
            $keptStrips = [];

            foreach ($areas as $order => $drawnArea) {
                $area = Area::findOrNew($drawnArea['id']);
                $area->fill(['name' => $drawnArea['name'], 'sort_order' => $order])->save();
                $keptAreas[] = $area->id;

                foreach ($drawnArea['strips'] as $drawnStrip) {
                    $strip = Strip::findOrNew($drawnStrip['id']);
                    $strip->fill(['area_id' => $area->id, 'prefix' => $drawnStrip['prefix']])->save();
                    $keptStrips[] = $strip->id;

                    foreach ($drawnStrip['sockets'] as $socket) {
                        $strip->sockets()->updateOrCreate(['number' => $socket['number']], ['col' => $socket['col'], 'row' => $socket['row']]);
                    }
                }
            }

            Strip::whereKeyNot($keptStrips)->delete();
            Area::whereKeyNot($keptAreas)->delete();

            return collect();
        });
    }
}
