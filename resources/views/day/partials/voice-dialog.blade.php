{{-- Listening to «سجل 3 جوالات على أبو سامي» (resources/js/behaviors/voice-entry.js).
     It fills in the recording window; nothing is recorded until a button there is pressed. --}}
<dialog data-voice aria-labelledby="voice-title"
    class="group/voice m-auto w-[min(100%-2rem,30rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45 max-lg:mb-4">
    <div class="animate-drop overflow-hidden rounded-3xl border border-rule bg-white shadow-2xl shadow-ink/25">
        <header class="flex items-center gap-3 px-5 pb-4 pt-5">
            <span class="relative flex size-12 shrink-0 items-center justify-center rounded-full bg-brand text-white">
                <span aria-hidden="true" class="absolute inset-0 hidden animate-listen rounded-full bg-brand group-data-[state=listening]/voice:block"></span>
                <x-mic-icon class="relative size-6" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="voice-title" data-voice-title role="status" class="text-xl font-extrabold">تكلّم الآن</h2>
                <p class="text-sm text-ink-muted">مثل: سجل 3 جوالات على أبو سامي</p>
            </div>
        </header>

        <div class="ledger-paper flex min-h-30 items-center border-y border-rule py-5 pe-5 ps-14">
            <p data-voice-text class="text-xl font-bold leading-10"></p>
        </div>

        <p data-voice-error role="alert" hidden class="mx-5 mt-4 rounded-lg bg-debit-soft px-3 py-2 text-sm font-bold text-debit"></p>

        <div class="grid grid-cols-2 gap-2 px-5 pt-4">
            <x-button type="button" variant="secondary" data-voice-cancel>إلغاء</x-button>
            <x-button type="button" data-voice-done>تم</x-button>
            <x-button type="button" data-voice-again hidden>إعادة المحاولة</x-button>
        </div>

        <p class="px-5 pb-5 pt-3 text-center text-xs text-ink-muted">يتحوّل الصوت إلى نص عبر خدمة المتصفح (Google في كروم).</p>
    </div>
</dialog>
