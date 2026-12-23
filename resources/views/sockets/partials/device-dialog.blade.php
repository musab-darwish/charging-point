{{-- What is on a socket and whose it is; filled from the pressed device (resources/js/behaviors/shop-map.js) --}}
<dialog data-device-dialog aria-labelledby="device-title" class="m-auto w-[min(100%-2rem,26rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45">
    <div class="max-h-[calc(100dvh-2rem)] animate-drop overflow-y-auto rounded-3xl border border-rule bg-white p-6 shadow-2xl shadow-ink/25">
        <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <p data-field="state" class="text-sm font-bold text-ink-muted"></p>
                <h2 id="device-title" data-field="label" class="mt-0.5 text-2xl font-extrabold wrap-anywhere"></h2>
            </div>
            <button type="button" data-device-close aria-label="إغلاق" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-paper">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
        </div>

        <a data-device-customer class="mt-3 flex min-h-14 items-center justify-between gap-3 rounded-xl bg-sheet px-4 py-2 transition hover:bg-paper">
            <span data-field="customer" class="text-lg font-bold wrap-anywhere"></span>
            <span data-field="phone" dir="ltr" class="shrink-0 text-sm tabular-nums text-ink-muted"></span>
        </a>

        <dl class="mt-4 space-y-2 text-sm">
            <div class="flex justify-between gap-3"><dt class="text-ink-muted">وُضع</dt><dd data-field="since" class="font-bold"></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-ink-muted">سعره</dt><dd class="font-bold tabular-nums"><span data-field="price"></span> ₪</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-ink-muted">الدفع</dt><dd data-device-payment class="font-bold"></dd></div>
        </dl>

        <form method="POST" data-pickup-form data-submit-lock data-stay class="mt-6 grid gap-2">
            @csrf
            <input type="hidden" name="form_token" value="{{ $pickUpToken }}">
            <button type="submit" name="pay_now" value="1" data-pickup-paid class="inline-flex h-12 items-center justify-center rounded-xl bg-credit px-4 font-bold text-white transition hover:bg-credit/90 active:scale-[.97] aria-busy:opacity-70"></button>
            <button type="submit" data-pickup-only class="inline-flex h-12 items-center justify-center rounded-xl border-2 border-rule-strong px-4 font-bold transition hover:bg-paper active:scale-[.97] aria-busy:opacity-70"></button>
        </form>

        <div class="mt-2 grid grid-cols-2 gap-2 has-[[data-ready-form][hidden]]:grid-cols-1">
            <form method="POST" data-ready-form data-submit-lock data-stay>
                @csrf
                @method('PATCH')
                <button type="submit" class="h-12 w-full rounded-xl border-2 border-rule-strong font-bold transition hover:bg-paper active:scale-[.97] aria-busy:opacity-70">انتهى الشحن</button>
            </form>
            <button type="button" data-start-move class="h-12 rounded-xl border-2 border-rule-strong font-bold transition hover:bg-paper active:scale-[.97]"></button>
        </div>
        <p class="mt-4 text-xs leading-relaxed text-ink-muted">سُجّل بالخطأ؟ ألغِ شغله من «تصحيح خطأ» في شغل اليوم، فيُزال من هنا أيضاً.</p>
    </div>
</dialog>
