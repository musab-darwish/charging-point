@extends('layouts.app')

@section('title', 'الأباريز')

@php
    $since = fn ($moment) => match (true) {
        $moment->isToday() => 'اليوم '.$moment->format('H:i'),
        $moment->isYesterday() => 'أمس '.$moment->format('H:i'),
        default => $moment->translatedFormat('l j F، H:i'),
    };
    // Everything the device window shows (resources/js/behaviors/shop-map.js).
    $details = fn ($device) => json_encode([
        'label' => $device->label(),
        'customer' => $device->customer->name,
        'customerUrl' => route('customers.show', $device->customer),
        'phone' => $device->customer->phone_display,
        'place' => $device->socket?->label(),
        'state' => $device->socket ? 'على الإبريز '.$device->socket->label() : ($device->ready_at ? 'جاهز للاستلام' : 'ينتظر إبريزاً'),
        'since' => $since($device->placed_at).'، '.$device->placed_at->diffForHumans(),
        'price' => $device->transaction->amount,
        'due' => $dues[$device->id],
        'ready' => $device->ready_at !== null,
        'readyUrl' => route('devices.ready', $device),
        'moveUrl' => route('devices.move', $device),
        'pickUpUrl' => route('devices.pickup', $device),
    ]);
    $search = fn ($device) => $device->customer->name.' '.$device->customer->phone_local.' '.$device->label();
    $lists = [
        ['ينتظر إبريزاً', $waiting, 'أجهزة وصلت ولم توضع على إبريز بعد.'],
        ['جاهز للاستلام', $ready, 'انتهى شحنها وفُصلت، وتنتظر أصحابها.'],
    ];
@endphp

@section('content')
    <div class="space-y-6" data-shop-map data-live>
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-3xl font-extrabold">الأباريز</h1>
                @if ($socketCount)
                    <p class="mt-1 text-ink-muted"><b class="tabular-nums text-ink">{{ $onSockets->count() }}</b> مشغول من <b class="tabular-nums text-ink">{{ $socketCount }}</b></p>
                @endif
            </div>

            @if ($socketCount)
                <div class="flex items-center gap-3">
                    @can('draw-shop')
                        <a href="{{ route('sockets.edit') }}" class="inline-flex h-12 flex-1 items-center justify-center rounded-xl border border-rule-strong bg-white px-5 font-bold transition hover:bg-paper sm:flex-none">رسم المحل</a>
                    @endcan
                    <button type="button" data-place
                        class="inline-flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-brand px-5 font-bold text-white transition duration-150 hover:bg-brand-deep active:scale-[.97] sm:flex-none">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                        وضع جهاز
                    </button>
                </div>
            @endif
        </header>

        @if (! $socketCount)
            <div class="ledger-paper animate-rise rounded-2xl border border-rule py-14 ps-14 pe-6 text-center">
                <p class="text-lg font-bold">لم يُرسم المحل بعد</p>
                @can('draw-shop')
                    <p class="mt-1 text-ink-muted">ارسم المشتركات كما هي مرتّبة عندك، لتعرف مكان كل جهاز.</p>
                    <a href="{{ route('sockets.edit') }}" class="mt-5 inline-flex h-12 items-center rounded-xl bg-brand px-6 font-bold text-white transition hover:bg-brand-deep">رسم المحل</a>
                @else
                    <p class="mt-1 text-ink-muted">يرسمه المالك مرة واحدة، ثم تظهر الأباريز هنا.</p>
                @endcan
            </div>
        @else
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <label for="device-search" class="sr-only">ابحث عن جهاز</label>
                    <span class="pointer-events-none absolute inset-y-0 start-4 flex items-center text-ink-muted">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-4-4" /></svg>
                    </span>
                    <input id="device-search" type="search" autocomplete="off" placeholder="أين جهاز فلان؟" data-device-search
                        class="block h-12 w-full rounded-xl border border-rule-strong bg-white ps-12 pe-4 transition placeholder:text-ink-muted/60 hover:border-ink-muted focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15">
                </div>
                <ul class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <li class="flex items-center gap-1.5"><span class="size-4 rounded border border-rule-strong bg-white"></span>فارغ</li>
                    <li class="flex items-center gap-1.5"><span class="size-4 rounded bg-brand"></span>مشغول</li>
                    <li class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-debit"></span>منذ أمس أو قبله</li>
                    @if ($map->usableCount() < $map->sockets->count())
                        <li class="flex items-center gap-1.5"><span class="size-4 rounded border-2 border-dashed border-ink-muted/60"></span>موصول به مشترك</li>
                    @endif
                </ul>
            </div>
            <p data-search-result role="status" hidden class="rounded-xl bg-brand-soft px-4 py-3 font-bold"></p>

            @foreach ($areas as $area)
                @php
                    $sockets = $area->strips->flatMap->sockets;
                    [$left, $top] = [$sockets->min('col'), $sockets->min('row')];
                    [$columns, $rows] = [$sockets->max('col') - $left + 1, $sockets->max('row') - $top + 1];
                    $cables = $map->cables($area);
                @endphp
                <section aria-labelledby="area-{{ $area->id }}" class="animate-rise rounded-2xl border border-rule bg-white p-3 sm:p-5">
                    <h2 id="area-{{ $area->id }}" class="mb-3 text-lg font-extrabold">{{ $area->name }}</h2>
                    {{-- Drawn left to right whatever the page's direction: it is a plan of a real place. --}}
                    <div dir="ltr" data-map-scroll class="overflow-x-auto pb-1">
                        <div class="relative mx-auto grid w-max" style="grid-template-columns: repeat({{ $columns }}, 3.25rem); grid-template-rows: repeat({{ $rows }}, 3.25rem)">
                            @foreach ($sockets as $socket)
                                @php $device = $onSockets->get($socket->id); @endphp
                                <div class="bg-paper p-0.5" style="grid-column: {{ $socket->col - $left + 1 }}; grid-row: {{ $socket->row - $top + 1 }}">
                                    @if ($socket->isLink())
                                        <div role="img" aria-label="{{ $socket->label() }}: موصول به {{ $socket->branches->map->name()->implode('، ') }}"
                                            class="flex size-full items-center justify-center rounded-lg border-2 border-dashed border-ink-muted/60 text-sm font-extrabold text-ink-muted">{{ $socket->label() }}</div>
                                    @elseif ($device)
                                        <button type="button" data-device="{{ $details($device) }}" data-search="{{ $search($device) }}"
                                            aria-label="{{ $socket->label() }}: {{ $device->label() }} باسم {{ $device->customer->name }}"
                                            class="relative flex size-full flex-col items-center justify-center rounded-lg bg-brand px-0.5 leading-tight text-white transition hover:bg-brand-deep active:scale-[.95] data-[found=false]:opacity-30 data-[found=true]:ring-3 data-[found=true]:ring-credit">
                                            <span class="text-sm font-extrabold">{{ $socket->label() }}</span>
                                            <span dir="rtl" class="w-full truncate text-center text-[11px]">{{ $device->customer->name }}</span>
                                            @unless ($device->placed_at->isToday())
                                                <span class="absolute end-1 top-1 size-2.5 rounded-full border border-white bg-debit"></span>
                                            @endunless
                                        </button>
                                    @else
                                        <button type="button" data-socket="{{ $socket->id }}" data-label="{{ $socket->label() }}" aria-label="{{ $socket->label() }}: فارغ"
                                            class="flex size-full items-center justify-center rounded-lg border border-rule-strong bg-white text-sm font-extrabold transition hover:border-brand hover:bg-brand-soft active:scale-[.95] in-data-[moving=true]:border-2 in-data-[moving=true]:border-credit in-data-[moving=true]:bg-credit-soft">{{ $socket->label() }}</button>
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
                </section>
            @endforeach

            <div class="grid items-start gap-6 lg:grid-cols-2">
                @foreach ($lists as [$title, $devices, $about])
                    @continue($devices->isEmpty())
                    <section class="animate-rise overflow-hidden rounded-2xl border border-rule bg-white" aria-label="{{ $title }}">
                        <header class="border-b border-rule bg-sheet/60 px-4 py-3 sm:px-5">
                            <h2 class="text-lg font-extrabold">{{ $title }} <span class="tabular-nums text-ink-muted">({{ $devices->count() }})</span></h2>
                            <p class="text-sm text-ink-muted">{{ $about }}</p>
                        </header>
                        <ul class="divide-y divide-dashed divide-rule">
                            @foreach ($devices as $device)
                                <li>
                                    <button type="button" data-device="{{ $details($device) }}" data-search="{{ $search($device) }}"
                                        class="flex min-h-14 w-full items-center gap-3 px-4 py-2.5 text-start transition hover:bg-paper/60 data-[found=false]:opacity-30 data-[found=true]:bg-credit-soft sm:px-5">
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate font-bold">{{ $device->customer->name }}</span>
                                            <span class="block truncate text-sm text-ink-muted">{{ $device->label() }} · {{ $since($device->placed_at) }}</span>
                                        </span>
                                        @if (bccomp($dues[$device->id], '0', 2) > 0)
                                            <span class="shrink-0 font-bold tabular-nums text-debit">{{ $dues[$device->id] }} ₪</span>
                                        @else
                                            <span class="shrink-0 text-sm font-bold text-credit">مدفوع</span>
                                        @endif
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            @if ($pickedUp->isNotEmpty())
                <details class="rounded-2xl border border-rule bg-white">
                    <summary class="flex min-h-13 cursor-pointer items-center px-4 font-bold sm:px-5">استُلمت اليوم ({{ $pickedUp->count() }})</summary>
                    <ul class="divide-y divide-dashed divide-rule border-t border-rule">
                        @foreach ($pickedUp as $device)
                            <li class="flex items-center gap-3 px-4 py-2 sm:px-5">
                                <p class="min-w-0 flex-1 truncate"><b>{{ $device->customer->name }}</b> <span class="text-sm text-ink-muted">{{ $device->label() }} · {{ $device->picked_up_at->format('H:i') }}</span></p>
                                <form method="POST" action="{{ route('devices.put-back', $device) }}" data-submit-lock data-stay data-safe-again>
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="h-11 rounded-lg px-3 text-sm font-bold text-ink-muted transition hover:bg-paper hover:text-ink">لم يُستلم</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif

            {{-- Choosing the socket a device goes to --}}
            <div data-move-bar hidden class="fixed inset-x-0 bottom-20 z-30 px-4 lg:bottom-6">
                <form method="POST" data-move-form data-submit-lock data-stay data-safe-again class="mx-auto flex max-w-lg animate-rise items-center gap-3 rounded-2xl bg-credit py-2 ps-5 pe-2 text-white shadow-lg shadow-ink/20">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="socket_id" data-move-socket>
                    <p class="min-w-0 flex-1 font-bold">اضغط على إبريز فارغ لوضع <span data-move-label></span></p>
                    <button type="button" data-move-cancel class="h-11 shrink-0 rounded-xl px-4 font-bold transition hover:bg-white/15">إلغاء</button>
                </form>
            </div>

            @include('sockets.partials.place-dialog')
            @include('sockets.partials.device-dialog')
        @endif
    </div>
@endsection
