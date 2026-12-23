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
     * @param  list<array{id: int|null, name: string, strips: list<array{id: int|null, key?: string, parent?: array{strip: string, number: int}|null, adapter?: bool, prefix: string, sockets: list<array{number: int, col: int, row: int}>}>}>  $areas
     * @return Collection<int, string> labels of sockets holding a device that the drawing removes or plugs a strip into; when any, nothing is saved
     */
    public function handle(array $areas): Collection
    {
        return DB::transaction(function () use ($areas) {
            // Locked, so nothing is plugged into a socket while it is being removed.
            $sockets = Socket::with('strip')->lockForUpdate()->get();
            $drawn = collect($areas)->flatMap(fn (array $area) => $area['strips'])->whereNotNull('id')->keyBy('id');

            $parents = collect($areas)->flatMap(fn (array $area) => $area['strips'])->pluck('parent')->filter();

            $removed = $sockets->reject(fn (Socket $socket) => $drawn->has($socket->strip_id)
                && collect($drawn[$socket->strip_id]['sockets'])->contains('number', $socket->number));

            // Sockets that now feed a strip. One on a strip drawn just now can't hold a device.
            $ids = $drawn->mapWithKeys(fn (array $strip) => [$strip['key'] ?? '' => $strip['id']]);
            $links = $parents->map(fn (array $parent) => $sockets->first(fn (Socket $socket) => $socket->strip_id == ($ids[$parent['strip']] ?? null) && $socket->number === $parent['number']))->filter();

            $busy = Device::whereIn('socket_id', $removed->concat($links)->pluck('id'))->pluck('socket_id');

            if ($busy->isNotEmpty()) {
                return $sockets->whereIn('id', $busy)->map(fn (Socket $socket) => $socket->label())->values();
            }

            // Unplug everything first, so sockets can go and cables can swap places.
            Strip::whereNotNull('parent_socket_id')->update(['parent_socket_id' => null]);
            Socket::whereKey($removed->pluck('id'))->delete();

            $keptAreas = [];
            $keptStrips = [];
            $byKey = [];

            foreach ($areas as $order => $drawnArea) {
                $area = Area::findOrNew($drawnArea['id']);
                $area->fill(['name' => $drawnArea['name'], 'sort_order' => $order])->save();
                $keptAreas[] = $area->id;

                foreach ($drawnArea['strips'] as $drawnStrip) {
                    $strip = Strip::findOrNew($drawnStrip['id']);
                    $strip->fill(['area_id' => $area->id, 'prefix' => $drawnStrip['prefix'], 'is_adapter' => $drawnStrip['adapter'] ?? false])->save();
                    $keptStrips[] = $strip->id;
                    $byKey[$drawnStrip['key'] ?? ''] = [$strip->id, $drawnStrip['parent'] ?? null];

                    foreach ($drawnStrip['sockets'] as $socket) {
                        $strip->sockets()->updateOrCreate(['number' => $socket['number']], ['col' => $socket['col'], 'row' => $socket['row']]);
                    }
                }
            }

            foreach ($byKey as [$id, $parent]) {
                if ($parent) {
                    $socket = Socket::where('strip_id', $byKey[$parent['strip']][0])->where('number', $parent['number'])->sole();
                    Strip::whereKey($id)->update(['parent_socket_id' => $socket->id]);
                }
            }

            Strip::whereKeyNot($keptStrips)->delete();
            Area::whereKeyNot($keptAreas)->delete();

            return collect();
        });
    }
}
