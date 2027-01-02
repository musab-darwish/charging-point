{{-- Listening to «أبو سامي جاب 3 جوالات» (resources/js/behaviors/voice-entry.js).
     For one customer it fills in the recording window; for several it goes on listening and
     gathers them, then opens the group window. Nothing is recorded until a button there is pressed. --}}
<dialog data-voice data-names-url="{{ route('customers.names') }}" aria-labelledby="voice-title"
    class="group/voice m-auto w-[min(100%-2rem,30rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45 max-lg:mb-4">
    <div class="flex max-h-[calc(100dvh-2rem)] animate-drop flex-col overflow-hidden rounded-3xl border border-rule bg-white shadow-2xl shadow-ink/25">
        <fieldset data-voice-modes class="m-5 mb-0 grid shrink-0 grid-cols-2 gap-1 rounded-xl bg-paper p-1">
            <legend class="sr-only">لمن تسجّل؟</legend>
            @foreach (['one' => 'زبون واحد', 'several' => 'عدة زبائن'] as $mode => $label)
                <label class="flex h-11 cursor-pointer select-none items-center justify-center rounded-lg font-bold text-ink-muted transition has-checked:bg-white has-checked:text-ink has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-brand">
                    <input type="radio" name="voice_mode" value="{{ $mode }}" @checked($mode === 'one') class="sr-only">
                    {{ $label }}
                </label>
            @endforeach
        </fieldset>

        <header class="flex shrink-0 items-center gap-3 px-5 pb-4 pt-5">
            <span class="relative flex size-12 shrink-0 items-center justify-center rounded-full bg-brand text-white">
                <span aria-hidden="true" class="absolute inset-0 hidden animate-listen rounded-full bg-brand group-data-[state=listening]/voice:block"></span>
                <x-mic-icon class="relative size-6" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="voice-title" data-voice-title role="status" class="text-xl font-extrabold">تكلّم الآن</h2>
                <p data-voice-example class="text-sm text-ink-muted"></p>
            </div>
        </header>

        <div class="ledger-paper flex min-h-30 shrink-0 items-center border-y border-rule py-5 pe-5 ps-14">
            <p data-voice-text class="text-xl font-bold leading-10"></p>
        </div>

        {{-- Several customers: who was understood so far, the latest in sight --}}
        <ul data-voice-orders hidden aria-label="ما سُجّل في القائمة" class="min-h-0 flex-1 divide-y divide-rule overflow-y-auto px-5"></ul>

        <p data-voice-error role="alert" hidden class="mx-5 mt-4 shrink-0 rounded-lg bg-debit-soft px-3 py-2 text-sm font-bold text-debit"></p>

        <div class="flex shrink-0 gap-2 px-5 pt-4 *:flex-1 *:px-2">
            <x-button type="button" variant="secondary" data-voice-cancel>إلغاء</x-button>
            <x-button type="button" variant="secondary" data-voice-again hidden>إعادة المحاولة</x-button>
            <x-button type="button" data-voice-done>تم</x-button>
        </div>

        <p class="shrink-0 px-5 pb-5 pt-3 text-center text-xs text-ink-muted">يتحوّل الصوت إلى نص عبر خدمة المتصفح (Google في كروم).</p>
    </div>
</dialog>
