{{-- Which socket each device went on, right after recording work or later from the card (resources/js/behaviors/socket-picker.js) --}}
<dialog data-sockets-dialog data-open-for="{{ session('place') }}" aria-labelledby="sockets-title"
    class="m-auto w-[min(100%-1rem,60rem)] max-w-none overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45">
    <form method="POST" data-sockets-form data-submit-lock data-stay data-safe-again
        class="flex max-h-[calc(100dvh-1rem)] animate-drop flex-col rounded-3xl border border-rule bg-sheet shadow-2xl shadow-ink/25">
        @csrf
        <div data-sockets-fields></div>

        <header class="px-4 pb-3 pt-5 sm:px-6">
            <h2 id="sockets-title" class="text-xl font-extrabold">أين وضعت الأجهزة؟</h2>
            <p class="text-sm text-ink-muted"><span data-sockets-saved hidden>سُجّل الشغل. </span>اضغط على إبريز كل جهاز لـ<b data-sockets-customer class="text-ink"></b>.</p>
            @if (session('place') && session('error'))
                <p role="alert" class="mt-3 rounded-xl bg-debit-soft px-4 py-3 text-sm font-bold text-debit">{{ session('error') }}</p>
            @endif
            <div data-sockets-units role="group" aria-label="الأجهزة" class="mt-3 flex gap-2 overflow-x-auto pb-1"></div>
        </header>

        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto border-y border-rule bg-white p-3 sm:p-5">
            @foreach ($shopMap->areas->filter(fn ($area) => $area->strips->isNotEmpty()) as $area)
                <section aria-label="{{ $area->name }}">
                    <h3 class="mb-2 font-extrabold">{{ $area->name }}</h3>
                    @include('sockets.partials.area', ['map' => $shopMap, 'cell' => 'sockets.partials.pick-cell'])
                </section>
            @endforeach
        </div>

        <footer class="grid grid-cols-2 gap-3 p-4 sm:px-6">
            <button type="button" data-sockets-later class="h-12 rounded-xl border border-rule-strong bg-white font-bold transition hover:bg-paper">لاحقاً</button>
            <button type="submit" disabled data-sockets-save class="h-12 rounded-xl bg-brand font-bold text-white transition hover:bg-brand-deep active:scale-[.98] disabled:opacity-40 aria-busy:opacity-70">حفظ</button>
        </footer>
    </form>
</dialog>
