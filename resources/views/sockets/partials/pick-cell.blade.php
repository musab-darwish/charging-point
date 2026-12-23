@if ($device = $onSockets->get($socket->id))
    <div role="img" aria-label="{{ $socket->label() }}: مشغول، {{ $device->customer->name }}" class="flex size-full flex-col items-center justify-center rounded-lg bg-brand/45 px-0.5 leading-tight text-white">
        <span class="text-sm font-extrabold {{ mb_strlen($socket->label()) > 3 ? 'in-data-[view=whole]:text-xl' : 'in-data-[view=whole]:text-(length:--map-label)' }}">{{ $socket->label() }}</span>
        <span dir="rtl" class="w-full truncate text-center text-[11px] in-data-[view=whole]:hidden">{{ $device->customer->name }}</span>
    </div>
@else
    <button type="button" data-pick="{{ $socket->id }}" data-label="{{ $socket->label() }}" aria-pressed="false"
        class="flex size-full flex-col items-center justify-center rounded-lg border border-rule-strong bg-white px-0.5 leading-tight transition hover:border-credit hover:bg-credit-soft active:scale-[.95] aria-pressed:border-credit aria-pressed:bg-credit aria-pressed:text-white">
        <span class="text-sm font-extrabold {{ mb_strlen($socket->label()) > 3 ? 'in-data-[view=whole]:text-xl' : 'in-data-[view=whole]:text-(length:--map-label)' }}">{{ $socket->label() }}</span>
        <span data-pick-device dir="rtl" class="w-full truncate text-center text-[11px] in-data-[view=whole]:hidden empty:hidden"></span>
    </button>
@endif
