{{-- No answer from the server while saving (resources/js/behaviors/stay.js) --}}
<dialog id="connection-dialog" aria-labelledby="connection-dialog-title"
    class="group m-auto w-[min(100%-2rem,26rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45">
    <div class="animate-drop rounded-3xl border border-rule bg-white px-6 pb-6 pt-8 text-center shadow-2xl shadow-ink/25 sm:px-8">
        <span class="mx-auto flex size-18 items-center justify-center rounded-full bg-paper text-ink">
            <svg class="size-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M8.5 15.5a5 5 0 0 1 7 0M5 12a10 10 0 0 1 4-2.4M19 12a10 10 0 0 0-5.5-2.8M2 8.5a15 15 0 0 1 4-2.6M22 8.5A15 15 0 0 0 10.5 5M12 19.5v.01" /></svg>
        </span>
        <h2 id="connection-dialog-title" data-connection-title class="mt-6 text-2xl font-extrabold"></h2>
        <div role="status" class="mx-auto mt-3 max-w-xs leading-relaxed text-ink-muted">
            <p data-connection-safe>ما كتبته محفوظ هنا. <b class="text-ink">لا تسجّله من جديد:</b> إعادة المحاولة لا تسجّله مرتين.</p>
            <p data-connection-unsure>لم نتأكد إن كان التغيير قد حُفظ. حدّث الصفحة لترى ما حُفظ.</p>
            <p data-connection-auto class="mt-2 text-sm font-bold">نعيد المحاولة تلقائياً…</p>
        </div>
        <div class="mt-7 grid gap-2">
            <button type="button" data-connection-again class="h-12 rounded-xl bg-brand font-bold text-white transition hover:bg-brand-deep active:scale-[.97] group-data-[trying=true]:opacity-70">إعادة المحاولة الآن</button>
            <button type="button" data-connection-reload class="h-12 rounded-xl bg-brand font-bold text-white transition hover:bg-brand-deep active:scale-[.97]">تحديث الصفحة</button>
            <button type="button" data-connection-stop class="h-11 rounded-xl font-bold text-ink-muted transition hover:bg-paper hover:text-ink">العودة إلى ما كتبته</button>
        </div>
    </div>
</dialog>
