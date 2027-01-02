{{-- The work of several customers, said in one go: a card for each to look over, then one button
     records them all, or none (resources/js/behaviors/work-group.js). Filled in by voice. --}}
@php
    $oldOrders = collect(old('orders', []));
    $oldCustomers = \App\Models\Customer::findMany($oldOrders->pluck('customer_id')->filter())->keyBy('id');
    $oldGroup = $oldOrders->map(function (array $order) use ($oldCustomers) {
        $customer = $oldCustomers->get($order['customer_id'] ?? null);

        return [
            'customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name, 'balance' => $customer->balance(), 'walkIn' => $customer->is_walk_in] : null,
            'newCustomer' => $order['new_customer_name'] ?? null,
            'paid' => (bool) ($order['pay_now'] ?? false),
            'items' => array_values($order['items'] ?? []),
        ];
    })->values();
@endphp

<dialog data-group aria-labelledby="group-title"
    class="m-0 h-dvh max-h-none w-full max-w-none overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45 lg:m-auto lg:h-[min(100dvh-3rem,54rem)] lg:w-[min(100%-3rem,64rem)]">
    <form method="POST" action="{{ route('work.group') }}" data-submit-lock data-stay data-group-form data-old="{{ $oldGroup->toJson() }}"
        class="flex h-full flex-col overflow-hidden bg-sheet max-lg:animate-sheet-up lg:animate-drop lg:rounded-3xl lg:border lg:border-rule lg:shadow-2xl lg:shadow-ink/25">
        @csrf
        <input type="hidden" name="date" value="{{ $day->format('Y-m-d') }}">
        <input type="hidden" name="form_token" value="{{ $groupToken }}">

        <header class="flex shrink-0 items-center gap-3 border-b border-rule bg-white px-5 py-3">
            <div class="min-w-0 flex-1">
                <h2 id="group-title" class="text-lg font-extrabold">عدة زبائن</h2>
                @unless ($day->isToday())
                    <p class="text-sm font-bold">يُسجَّل بتاريخ {{ $day->translatedFormat('j F') }}.</p>
                @endunless
            </div>
            <button type="button" data-open-voice="several" class="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-lg border border-rule-strong bg-white px-3 text-sm font-bold transition hover:bg-paper active:scale-[.97]">
                <x-mic-icon class="size-5" />
                إضافة بالصوت
            </button>
            <button type="button" data-group-close aria-label="إغلاق" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-paper">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
        </header>

        <ul data-orders class="grid min-h-0 flex-1 grid-cols-1 content-start items-start gap-3 overflow-y-auto px-4 py-4 lg:grid-cols-2 lg:px-5"></ul>

        <footer class="shrink-0 border-t border-rule bg-white px-5 pt-3.5 pb-[max(1rem,env(safe-area-inset-bottom))]">
            <p data-group-error role="alert" @unless ($oldGroup->isNotEmpty() && $errors->any()) hidden @endunless class="mb-3 rounded-lg bg-debit-soft px-3 py-2 text-sm font-bold text-debit">{{ $oldGroup->isNotEmpty() ? $errors->first() : '' }}</p>
            <div class="flex items-center gap-4">
                <div class="min-w-0 flex-1">
                    <p data-group-count class="text-sm font-bold text-ink-muted"></p>
                    <p class="text-2xl font-extrabold tabular-nums"><span data-group-total>0.00</span> <span class="text-base text-ink-muted">₪</span></p>
                </div>
                <x-button>تسجيل الكل</x-button>
            </div>
        </footer>
    </form>

    {{-- One customer: a line to check at a glance, and under it the rest, open only when something
         is left to settle. __order__ becomes the card's number. --}}
    <template data-order-template>
        <li data-order class="group/order min-w-0 scroll-my-4 animate-rise rounded-2xl border border-rule bg-white">
            <input type="hidden" name="orders[__order__][customer_id]" data-customer-id>
            <input type="hidden" name="orders[__order__][new_customer_name]" data-new-customer>

            <button type="button" data-order-toggle aria-expanded="false" class="flex min-h-16 w-full items-center gap-3 rounded-2xl px-3.5 py-2.5 text-start transition hover:bg-sheet/60">
                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-2">
                        <span data-order-name class="truncate text-lg font-bold"></span>
                        <span data-order-paid hidden class="shrink-0 rounded-md bg-credit-soft px-1.5 py-0.5 text-xs font-bold text-credit">واصل</span>
                    </span>
                    <span data-order-items class="block text-sm text-ink-muted"></span>
                </span>
                <span class="shrink-0 text-lg font-extrabold tabular-nums"><span data-order-total></span> <span class="text-sm text-ink-muted">₪</span></span>
                <svg class="size-5 shrink-0 text-ink-muted transition group-data-open/order:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
            </button>

            <div data-order-body hidden class="space-y-3 border-t border-rule p-3">
                <div class="flex items-start gap-2">
                    <p data-order-said class="min-w-0 flex-1 pt-2 text-sm text-ink-muted"></p>
                    <button type="button" data-remove-order class="h-11 shrink-0 rounded-lg px-3 text-sm font-bold text-ink-muted transition hover:bg-debit-soft hover:text-debit">إزالة</button>
                </div>

                <p data-order-unknown hidden class="rounded-lg bg-debit-soft px-3 py-2 text-sm font-bold text-debit"></p>

                <div>
                    @include('partials.customer-picker', ['pickerId' => 'order-__order__', 'walkIn' => $walkIn, 'next' => '[data-none]'])
                    <p data-order-who hidden class="mt-1.5 text-sm font-medium text-debit">اضغط على الاسم واختر صاحبه، أو أضفه زبوناً جديداً.</p>
                    <div data-order-perhaps role="group" aria-label="هل تقصد؟" hidden class="mt-2 flex flex-wrap items-center gap-2"></div>
                </div>

                <div data-order-choices class="space-y-3 rounded-xl bg-paper/60 p-3 empty:hidden"></div>

                <ul data-cart class="space-y-2 empty:hidden"></ul>
                <p data-cart-empty class="text-sm font-medium text-debit">لا توجد أصناف بعد.</p>

                <div class="flex items-center gap-3">
                    <label class="min-w-0 flex-1">
                        <span class="sr-only">إضافة صنف</span>
                        <select data-order-add class="h-11 w-full rounded-lg border border-dashed border-rule-strong bg-white px-2.5 text-sm font-bold text-ink-muted transition hover:border-ink-muted focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15">
                            <option value="">+ إضافة صنف</option>
                            @foreach ($priceGroups->flatten() as $item)
                                <option value="{{ $item->id }}">{{ $item->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="shrink-0 text-lg font-extrabold tabular-nums"><span data-cart-total>0.00</span> <span class="text-sm text-ink-muted">₪</span></p>
                </div>

                <fieldset class="grid grid-cols-2 gap-1 rounded-xl bg-paper p-1">
                    <legend class="sr-only">الدفع</legend>
                    <label class="flex h-11 cursor-pointer select-none items-center justify-center rounded-lg text-sm font-bold text-ink-muted transition has-checked:bg-white has-checked:text-ink has-checked:shadow-sm has-disabled:cursor-not-allowed has-disabled:opacity-40 has-focus-visible:outline-2 has-focus-visible:outline-brand">
                        <input type="radio" name="orders[__order__][pay_now]" value="0" checked class="sr-only">
                        على الحساب
                    </label>
                    <label class="flex h-11 cursor-pointer select-none items-center justify-center rounded-lg text-sm font-bold text-ink-muted transition has-checked:bg-credit has-checked:text-white has-focus-visible:outline-2 has-focus-visible:outline-brand">
                        <input type="radio" name="orders[__order__][pay_now]" value="1" class="sr-only">
                        واصل نقداً
                    </label>
                </fieldset>
            </div>
        </li>
    </template>
</dialog>
