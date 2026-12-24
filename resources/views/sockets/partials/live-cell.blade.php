@php $device = $onSockets->get($socket->id); @endphp
@if ($device)
    <button type="button" data-device="{{ $details($device) }}" data-search="{{ $search($device) }}" data-search-also="{{ $device->label() }}"
        aria-label="{{ $socket->label() }}: {{ $device->label() }} باسم {{ $device->customer->name }}"
        class="relative flex size-full flex-col items-center justify-center rounded-lg bg-brand px-0.5 leading-tight text-white transition hover:bg-brand-deep active:scale-[.95] data-[found=false]:opacity-30 data-[found=true]:ring-3 data-[found=true]:ring-credit">
        <span class="text-sm font-extrabold {{ mb_strlen($socket->label()) > 3 ? 'in-data-[view=whole]:text-xl' : 'in-data-[view=whole]:text-(length:--map-label)' }}">{{ $socket->label() }}</span>
        <span dir="rtl" class="w-full truncate text-center text-[11px] in-data-[view=whole]:hidden">{{ $device->customer->name }}</span>
        @unless ($device->placed_at->isToday())
            <span class="absolute end-1 top-1 size-2.5 rounded-full border border-white bg-debit in-data-[view=whole]:size-5"></span>
        @endunless
    </button>
@else
    <button type="button" data-socket="{{ $socket->id }}" data-label="{{ $socket->label() }}" aria-label="{{ $socket->label() }}: فارغ"
        class="flex size-full items-center justify-center rounded-lg border border-rule-strong bg-white text-sm font-extrabold transition {{ mb_strlen($socket->label()) > 3 ? 'in-data-[view=whole]:text-xl' : 'in-data-[view=whole]:text-(length:--map-label)' }} hover:border-brand hover:bg-brand-soft active:scale-[.95] in-data-[moving=true]:border-2 in-data-[moving=true]:border-credit in-data-[moving=true]:bg-credit-soft">{{ $socket->label() }}</button>
@endif
