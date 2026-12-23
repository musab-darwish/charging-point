@php
    $reopen = ! old('date') && $errors->hasAny(['customer_id', 'new_customer_name', 'price_item_id', 'unit_price', 'note', 'socket_id']);
    $oldCustomer = $reopen && old('customer_id') ? \App\Models\Customer::find(old('customer_id')) : null;
    $oldSocket = $reopen && old('socket_id') ? \App\Models\Socket::with('strip')->find(old('socket_id')) : null;
    $old = $reopen ? [
        'customer' => $oldCustomer ? ['id' => $oldCustomer->id, 'name' => $oldCustomer->name, 'balance' => $oldCustomer->balance(), 'oneTime' => $oldCustomer->is_one_time] : null,
        'newCustomer' => old('new_customer_name'),
        'socket' => $oldSocket ? ['id' => $oldSocket->id, 'label' => $oldSocket->label()] : null,
    ] : null;
    $error = fn (string ...$keys) => $reopen ? collect($keys)->map(fn ($key) => $errors->first($key))->first(fn ($text) => $text !== '') : null;
    $errorIcon = '<svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7.5v5.5M12 16.5v.01" /></svg>';
@endphp

{{-- A device left while no socket is free (resources/js/behaviors/shop-map.js).
     An empty socket opens the recording window instead (work-entry.js). --}}
<dialog data-place-dialog aria-labelledby="place-title" class="m-auto w-[min(100%-2rem,30rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45">
    <form method="POST" action="{{ route('devices.store') }}" data-submit-lock data-stay data-place-form data-old="{{ json_encode($old) }}"
        class="max-h-[calc(100dvh-2rem)] animate-drop overflow-y-auto rounded-3xl border border-rule bg-white p-6 shadow-2xl shadow-ink/25 sm:p-7">
        @csrf
        <input type="hidden" name="form_token" value="{{ $deviceToken }}">
        <input type="hidden" name="socket_id" data-place-socket>
        <input type="hidden" name="customer_id" data-customer-id>
        <input type="hidden" name="new_customer_name" data-new-customer>

        <div class="flex items-center gap-3">
            <div class="min-w-0 flex-1">
                <h2 id="place-title" class="text-xl font-extrabold">جهاز ينتظر إبريزاً</h2>
                <p data-place-where class="text-sm font-bold text-ink-muted"></p>
            </div>
            <button type="button" data-place-close aria-label="إغلاق" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-paper">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
        </div>
        @if ($error('socket_id'))
            <p class="mt-3 text-sm font-medium text-debit">{{ $error('socket_id') }}</p>
        @endif

        <div class="mt-5">
            <p class="mb-1.5 text-sm font-bold">لمن؟</p>
            @include('partials.customer-picker', ['pickerId' => 'device', 'next' => '[data-device-item]'])
            <p data-error-for="device-customer-search" @unless ($error('customer_id', 'new_customer_name')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('customer_id', 'new_customer_name') }}</span></p>
            <label data-device-one-time hidden class="mt-2 flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-rule px-3.5 py-2 has-checked:border-brand/50 has-checked:bg-brand-soft/30">
                <input type="checkbox" name="one_time" value="1" @checked($reopen && old('one_time')) class="size-5 shrink-0 accent-brand">
                <span><b>لمرة واحدة</b> <span class="text-sm text-ink-muted">لا يظهر في قائمة الزبائن.</span></span>
            </label>
        </div>

        <fieldset id="device-item" data-error-group="device-item" tabindex="-1" class="mt-5 outline-none">
            <legend class="mb-1.5 block text-sm font-bold">ما الجهاز؟</legend>
            @if ($priceItems->isEmpty())
                <p class="rounded-xl border border-dashed border-rule-strong bg-sheet px-4 py-3 text-sm">لا توجد أصناف شحن. يضيفها المالك من صفحة الأصناف والأسعار.</p>
            @endif
            <div class="grid grid-cols-2 gap-2">
                @foreach ($priceItems as $item)
                    <label class="flex min-h-13 cursor-pointer items-center gap-2 rounded-xl border-2 border-rule px-3 py-2 transition hover:border-brand/50 has-checked:border-brand has-checked:bg-brand-soft has-focus-visible:ring-4 has-focus-visible:ring-brand/15">
                        <input type="radio" name="price_item_id" value="{{ $item->id }}" data-device-item data-price="{{ $item->price }}" @checked($reopen && (string) old('price_item_id') === (string) $item->id) class="size-4.5 shrink-0 accent-brand">
                        <span class="min-w-0 text-sm font-bold leading-snug">{{ $item->name }}<span class="block tabular-nums text-ink-muted">{{ $item->price ? $item->price.' ₪' : 'سعر حر' }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <p data-error-for="device-item" @unless ($error('price_item_id')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('price_item_id') }}</span></p>

        <div class="mt-5 grid grid-cols-[7rem_minmax(0,1fr)] gap-3">
            <div>
                <label for="device-price" class="mb-1.5 block text-sm font-bold">السعر (₪)</label>
                <input id="device-price" name="unit_price" type="text" inputmode="decimal" autocomplete="off" dir="ltr" value="{{ $reopen ? old('unit_price') : '' }}"
                    @if ($error('unit_price')) aria-invalid="true" @endif
                    class="block h-12 w-full rounded-xl border border-rule-strong bg-white px-3 text-end text-lg font-extrabold tabular-nums transition focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15 aria-invalid:border-debit">
            </div>
            <div>
                <label for="device-note" class="mb-1.5 block text-sm font-bold">وصفه <span class="font-medium text-ink-muted">(اختياري)</span></label>
                <input id="device-note" name="note" type="text" autocomplete="off" maxlength="60" value="{{ $reopen ? old('note') : '' }}" placeholder="مثل: سامسونج أسود"
                    @if ($error('note')) aria-invalid="true" @endif
                    class="block h-12 w-full rounded-xl border border-rule-strong bg-white px-3 transition placeholder:text-ink-muted/60 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15 aria-invalid:border-debit">
            </div>
        </div>
        <p data-error-for="device-price" @unless ($error('unit_price')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('unit_price') }}</span></p>
        <p data-error-for="device-note" @unless ($error('note')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('note') }}</span></p>

        <div class="mt-6 grid grid-cols-2 gap-3">
            <button type="submit" class="h-12 rounded-xl bg-brand font-bold text-white transition hover:bg-brand-deep active:scale-[.97] aria-busy:opacity-70">على الحساب</button>
            <button type="submit" name="pay_now" value="1" class="h-12 rounded-xl bg-credit font-bold text-white transition hover:bg-credit/90 active:scale-[.97] aria-busy:opacity-70">وواصل كاش</button>
        </div>
    </form>
</dialog>
