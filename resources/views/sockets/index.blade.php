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
        'price' => $device->price(),
        'due' => $dues[$device->id],
        'ready' => $device->ready_at !== null,
        'readyUrl' => route('devices.ready', $device),
        'moveUrl' => route('devices.move', $device),
        'pickUpUrl' => route('devices.pickup', $device),
    ]);
    $search = fn ($device) => $device->customer->name.' '.$device->customer->phone_local.' '.$device->label();
    $lists = [
        ['waiting', 'ينتظر إبريزاً', $waiting, 'أجهزة وصلت ولم توضع على إبريز بعد.'],
        ['ready', 'جاهز للاستلام', $ready, 'انتهى شحنها وفُصلت، وتنتظر أصحابها.'],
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
                        جهاز ينتظر
                    </button>
                </div>
            @endif
        </header>

        @if (old('date'))
            @include('day.partials.errors')
        @endif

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
                <section aria-labelledby="area-{{ $area->id }}" class="animate-rise rounded-2xl border border-rule bg-white p-3 sm:p-5">
                    <h2 id="area-{{ $area->id }}" class="mb-3 text-lg font-extrabold">{{ $area->name }}</h2>
                    @include('sockets.partials.area', ['cell' => 'sockets.partials.live-cell'])
                </section>
            @endforeach

            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
                @foreach ($lists as [$key, $title, $devices, $about])
                    @continue($devices->isEmpty())
                    @php($owed = App\Support\DeviceDues::byCustomer($devices))
                    <section class="animate-rise overflow-hidden rounded-2xl border border-rule bg-white" aria-label="{{ $title }}">
                        <header class="border-b border-rule bg-sheet/60 px-4 py-3 sm:px-5">
                            <h2 class="text-lg font-extrabold">{{ $title }} <span class="tabular-nums text-ink-muted">({{ $devices->count() }})</span></h2>
                            <p class="text-sm text-ink-muted">{{ $about }}</p>
                        </header>
                        <ul class="divide-y divide-dashed divide-rule">
                            @foreach ($devices->groupBy('customer_id') as $customerId => $group)
                                <li>@include('sockets.partials.device-group', ['owed' => $owed[$customerId]])</li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            @if ($pickedUp->isNotEmpty())
                <details class="group rounded-2xl border border-rule bg-white" data-keep-open="picked-up">
                    <summary class="flex min-h-13 cursor-pointer list-none items-center gap-3 rounded-2xl px-4 font-bold transition hover:bg-paper/60 sm:px-5 [&::-webkit-details-marker]:hidden">
                        <svg class="size-5 shrink-0 text-ink-muted transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                        استُلمت اليوم ({{ $pickedUp->count() }})
                    </summary>
                    <ul class="divide-y divide-dashed divide-rule border-t border-rule">
                        @foreach ($pickedUp as $device)
                            @php($paid = $device->pickupPayment?->isReversed() === false ? $device->pickupPayment->amount : null)
                            <li class="flex items-center gap-3 px-4 py-2 sm:px-5">
                                <p class="min-w-0 flex-1">
                                    <span class="block truncate font-bold">{{ $device->customer->name }}</span>
                                    <span class="block truncate text-sm text-ink-muted">{{ $device->label() }} · {{ $device->picked_up_at->format('H:i') }}</span>
                                    @if ($paid)
                                        <span class="block text-sm font-bold text-credit">دفع <span class="tabular-nums">{{ $paid }} ₪</span></span>
                                    @endif
                                </p>
                                <form method="POST" action="{{ route('devices.put-back', $device) }}" data-submit-lock data-stay data-safe-again
                                    @if ($paid) data-confirm-title="تراجع عن التسليم" data-confirm-action="نعم، تراجع" data-confirm="يعود {{ $device->label() }} باسم {{ $device->customer->name }} إلى «جاهز للاستلام»، وتُلغى دفعته {{ $paid }} ₪." @endif>
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="inline-flex h-11 items-center gap-2 rounded-xl border border-rule-strong bg-white px-3.5 text-sm font-bold transition hover:border-ink-muted hover:bg-paper active:scale-[.97]">
                                        <svg class="size-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14L4 9l5-5" /><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11" /></svg>
                                        تراجع عن التسليم
                                    </button>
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

            @include('day.partials.entry-form', ['day' => now()->toImmutable()->startOfDay()])
            @include('sockets.partials.place-dialog')
            @include('sockets.partials.device-dialog')
        @endif
    </div>
@endsection
