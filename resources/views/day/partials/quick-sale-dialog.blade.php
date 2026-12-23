{{-- A drink over the counter: tap it, take the cash (resources/js/behaviors/quick-sale.js).
     Ordinary work of the walk-in customer, paid on the spot. --}}
@php
    $drinks = $priceGroups->get('drink', collect());
    $priced = $drinks->whereNotNull('price');
@endphp

<dialog data-quick-sale aria-labelledby="quick-sale-title"
    class="m-auto w-[min(100%-2rem,30rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45">
    <form method="POST" action="{{ route('work.store') }}" data-quick-sale-form data-submit-lock data-stay
        class="flex max-h-[calc(100dvh-2rem)] animate-drop flex-col rounded-3xl border border-rule bg-white shadow-2xl shadow-ink/25">
        @csrf
        <input type="hidden" name="date" value="{{ $day->format('Y-m-d') }}">
        <input type="hidden" name="form_token" value="{{ $saleToken }}">
        <input type="hidden" name="customer_id" value="{{ $walkIn->id }}">
        <input type="hidden" name="pay_now" value="1">
        <div data-sale-fields></div>

        <header class="flex items-start gap-3 px-5 pb-4 pt-5 sm:px-6">
            <div class="min-w-0 flex-1">
                <h2 id="quick-sale-title" class="text-xl font-extrabold">بيع سريع</h2>
                <p class="text-sm text-ink-muted">لمن يشتري ويدفع نقداً فوراً، بدون اسم.</p>
                @unless ($day->isToday())
                    <p class="mt-1 text-sm font-bold">يُسجَّل بتاريخ {{ $day->translatedFormat('j F') }}.</p>
                @endunless
            </div>
            <button type="button" data-quick-sale-close aria-label="إغلاق" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-paper">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
        </header>

        @if ($priced->isEmpty())
            <p class="px-5 pb-6 text-ink-muted sm:px-6">
                لا توجد مشروبات بسعر ثابت في قائمة الأسعار.
                @can('manage-prices')
                    <a href="{{ route('prices.create') }}" class="font-bold text-brand underline">أضفها</a> لتظهر هنا.
                @else
                    اطلب من المالك إضافتها.
                @endcan
            </p>
        @else
            <div class="min-h-0 flex-1 overflow-y-auto px-5 sm:px-6">
                <ul class="grid grid-cols-2 gap-2.5">
                    @foreach ($priced as $item)
                        <li class="group/item relative" data-sale-item="{{ json_encode(['id' => $item->id, 'name' => $item->name, 'price' => $item->price]) }}" data-chosen="false">
                            <button type="button" data-sale-add
                                class="flex min-h-24 w-full flex-col justify-between gap-1 rounded-xl border-2 border-rule-strong bg-white p-3 text-start transition duration-150 hover:border-brand active:scale-[.97] group-data-[chosen=true]/item:border-brand group-data-[chosen=true]/item:bg-brand-soft">
                                <span class="font-bold leading-snug">{{ $item->name }}</span>
                                <span class="flex min-h-8 items-center gap-1.5 text-sm font-extrabold tabular-nums">{{ $item->price }} ₪ <span data-sale-count aria-live="polite" class="text-lg text-credit"></span></span>
                            </button>
                            <button type="button" data-sale-less aria-label="إنقاص {{ $item->name }}"
                                class="absolute bottom-0.5 end-0.5 hidden size-11 items-center justify-center rounded-lg text-2xl font-bold transition hover:bg-white group-data-[chosen=true]/item:flex">−</button>
                        </li>
                    @endforeach
                </ul>

                @if ($priced->count() < $drinks->count())
                    <p class="mt-3 text-xs text-ink-muted">المشروبات بلا سعر ثابت تُسجَّل من «تسجيل شغل».</p>
                @endif
            </div>

            <footer class="px-5 pb-5 pt-4 sm:px-6">
                <p data-sale-error role="alert" hidden class="mb-3 rounded-lg bg-debit-soft px-3 py-2 text-sm font-bold text-debit">اضغط على ما بعته أولاً.</p>
                <button type="submit"
                    class="group inline-flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-credit text-lg font-bold text-white transition duration-150 hover:brightness-90 active:scale-[.98] aria-busy:opacity-80">
                    <svg class="hidden size-5 animate-spin-fast group-aria-busy:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>
                    مدفوع كاش <span data-sale-total class="tabular-nums"></span>
                </button>
            </footer>
        @endif
    </form>
</dialog>
