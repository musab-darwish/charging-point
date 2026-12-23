{{-- One area of the shop, every socket where it is. $cell: the view of a socket a device can go on. --}}
@php
    $sockets = $area->strips->flatMap->sockets;
    [$left, $top] = [$sockets->min('col'), $sockets->min('row')];
    [$columns, $rows] = [$sockets->max('col') - $left + 1, $sockets->max('row') - $top + 1];
    $cables = $map->cables($area);
@endphp
{{-- Drawn left to right whatever the page's direction: it is a plan of a real place. --}}
<div dir="ltr" data-map-scroll class="overflow-x-auto pb-1">
    <div class="relative mx-auto grid w-max" style="grid-template-columns: repeat({{ $columns }}, 3.25rem); grid-template-rows: repeat({{ $rows }}, 3.25rem)">
        @foreach ($sockets as $socket)
            <div class="bg-paper p-0.5" style="grid-column: {{ $socket->col - $left + 1 }}; grid-row: {{ $socket->row - $top + 1 }}">
                @if ($socket->isLink())
                    <div role="img" aria-label="{{ $socket->label() }}: موصول به {{ $socket->branches->map->name()->implode('، ') }}"
                        class="flex size-full items-center justify-center rounded-lg border-2 border-dashed border-ink-muted/60 text-sm font-extrabold text-ink-muted">{{ $socket->label() }}</div>
                @else
                    @include($cell)
                @endif
            </div>
        @endforeach
        @if ($cables->isNotEmpty())
            <svg viewBox="{{ $left }} {{ $top }} {{ $columns }} {{ $rows }}" stroke-width=".06" stroke-linecap="round" aria-hidden="true"
                class="pointer-events-none absolute inset-0 size-full fill-ink-muted stroke-ink-muted">
                @foreach ($cables as $cable)
                    @php $path = "M{$cable['x']} {$cable['y']}Q{$cable['bendX']} {$cable['bendY']} {$cable['endX']} {$cable['endY']}"; @endphp
                    {{-- A white edge, so it shows over the sockets it passes. --}}
                    <path d="{{ $path }}" fill="none" class="stroke-white" stroke-width=".14" />
                    <path d="{{ $path }}" fill="none" />
                    <circle cx="{{ $cable['x'] }}" cy="{{ $cable['y'] }}" r=".07" />
                @endforeach
            </svg>
        @endif
    </div>
</div>
