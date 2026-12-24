{{-- One customer's devices in a list: a single device is one row, more fold under the name.
     Needs $group, $owed (what the group still owes) and the page's $details, $search, $since. --}}
@php
    $single = $group->count() === 1;
    $customer = $group->first()->customer;
@endphp
@if ($single)
    <button type="button" data-device="{{ $details($group->first()) }}" data-search="{{ $search($group->first()) }}" data-search-also="{{ $group->first()->label() }}"
        class="flex min-h-14 w-full items-center gap-3 px-4 py-2.5 text-start transition hover:bg-paper/60 data-[found=false]:opacity-30 data-[found=true]:bg-credit-soft sm:px-5">
        <span class="min-w-0 flex-1">
            <span class="block truncate font-bold">{{ $customer->name }}</span>
            <span class="block truncate text-sm text-ink-muted">{{ $group->first()->label() }} · {{ $since($group->first()->placed_at) }}</span>
        </span>
        @include('sockets.partials.due', ['due' => $owed])
    </button>
@else
    <details class="group" data-keep-open="{{ $key }}-{{ $customer->id }}">
        <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 px-4 py-2.5 transition hover:bg-paper/60 sm:px-5 [&::-webkit-details-marker]:hidden">
            <svg class="size-5 shrink-0 text-ink-muted transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
            <span class="min-w-0 flex-1">
                <span class="block truncate font-bold">{{ $customer->name }}</span>
                <span class="block truncate text-sm text-ink-muted">{{ $group->countBy(fn ($device) => $device->transaction->description)->map(fn ($count, $label) => $count > 1 ? $label.' ×'.$count : $label)->join(' + ') }}</span>
            </span>
            @include('sockets.partials.due', ['due' => $owed])
        </summary>
        <ul class="divide-y divide-dashed divide-rule border-t border-dashed border-rule bg-sheet/60">
            @foreach ($group as $device)
                <li>
                    <button type="button" data-device="{{ $details($device) }}" data-search="{{ $search($device) }}" data-search-also="{{ $device->label() }}"
                        class="flex min-h-12 w-full items-center gap-3 py-2 ps-12 pe-4 text-start transition hover:bg-paper data-[found=false]:opacity-30 data-[found=true]:bg-credit-soft sm:ps-13 sm:pe-5">
                        <span class="min-w-0 flex-1"><b>{{ $device->label() }}</b> <span class="text-sm text-ink-muted">{{ $since($device->placed_at) }}</span></span>
                        @include('sockets.partials.due', ['due' => $dues[$device->id]])
                    </button>
                </li>
            @endforeach
        </ul>
    </details>
@endif
