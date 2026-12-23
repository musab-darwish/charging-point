<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Socket;
use App\Models\Strip;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;

/**
 * The whole drawing of the shop, loaded once and tied together, so a name
 * like 15-1 or the cable of a strip needs no further queries.
 */
final class ShopMap
{
    /** @var Collection<int, Area> */
    public readonly Collection $areas;

    /** @var Collection<int, Socket> by id */
    public readonly Collection $sockets;

    public function __construct()
    {
        $this->areas = Area::ordered()->with('strips.sockets')->get();

        $strips = $this->areas->flatMap(fn (Area $area) => $area->strips);
        $branches = $strips->whereNotNull('parent_socket_id')->groupBy('parent_socket_id');

        $this->sockets = $strips->flatMap(fn (Strip $strip) => $strip->sockets->each(fn (Socket $socket) => $socket
            ->setRelation('strip', $strip)
            ->setRelation('branches', $branches->get($socket->id, new Models))))->keyBy('id');

        $strips->each(fn (Strip $strip) => $strip->setRelation('parentSocket', $this->sockets->get($strip->parent_socket_id)));
    }

    /**
     * Sockets a device can go on: not the ones feeding another strip.
     */
    public function usableCount(): int
    {
        return $this->sockets->reject(fn (Socket $socket) => $socket->isLink())->count();
    }

    /**
     * The cables to draw in an area, each from the edge of the feeding socket's
     * cell to the edge of the nearest cell of the strip it feeds.
     *
     * @return Collection<int, array{x: float, y: float, bendX: float, bendY: float, endX: float, endY: float}> in cells
     */
    public function cables(Area $area): Collection
    {
        return $area->strips
            ->filter(fn (Strip $strip) => $strip->parentSocket?->strip->area_id === $area->id)
            ->map(function (Strip $strip) {
                $from = $strip->parentSocket;
                $to = $strip->sockets->sortBy(fn (Socket $socket) => ($socket->col - $from->col) ** 2 + ($socket->row - $from->row) ** 2)->first();

                [$dx, $dy] = [$to->col - $from->col, $to->row - $from->row];
                $edge = .42 / max(abs($dx), abs($dy), 1);

                [$x, $y] = [$from->col + .5, $from->row + .5];
                // A long one bends, to pass beside the names of the sockets on its way.
                $bend = max(abs($dx), abs($dy)) > 1 ? .75 / hypot($dx, $dy) : 0;
                $points = [
                    'x' => $x + $dx * $edge,
                    'y' => $y + $dy * $edge,
                    'bendX' => $x + $dx / 2 + $dy * $bend,
                    'bendY' => $y + $dy / 2 - $dx * $bend,
                    'endX' => $x + $dx * (1 - $edge),
                    'endY' => $y + $dy * (1 - $edge),
                ];

                return array_map(fn (float $point) => round($point, 3), $points);
            })
            ->values();
    }
}
