{{-- For the owner: a day passed without a backup (App\Support\BackupStatus, resources/js/behaviors/backup-notice.js).
     Red while the latest work has no copy; otherwise only a note about the missed days, until it is dismissed. --}}
@php
    $dayName = fn ($day) => $day->translatedFormat('l j-n');
@endphp
@if (! $backup->reachable || $backup->isBehind())
    <div role="alert" class="flex items-start gap-3 rounded-2xl bg-debit-soft px-5 py-4 text-debit">
        <svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7.5v5.5M12 16.5v.01" /></svg>
        <div class="min-w-0 text-sm leading-relaxed">
            @if (! $backup->reachable)
                <p class="text-base font-bold">مجلد النسخ الاحتياطي غير متاح</p>
                <p class="mt-1 font-medium">لن تُحفظ نسخة جديدة حتى يعود. تأكد أن Google Drive يعمل على اللابتوب.</p>
            @elseif (! $backup->last)
                <p class="text-base font-bold">لم تُحفظ أي نسخة احتياطية بعد</p>
                <p class="mt-1 font-medium">تُحفظ النسخة تلقائياً بعد دقائق من تشغيل اللابتوب.</p>
            @else
                <p class="text-base font-bold">لم تُحفظ نسخة احتياطية منذ يوم {{ $dayName($backup->last) }}</p>
                <p class="mt-1 font-medium">تُحفظ نسخة جديدة تلقائياً بعد دقائق من تشغيل اللابتوب. إن بقي هذا التنبيه، فتأكد أن Google Drive يعمل.</p>
            @endif
        </div>
    </div>
@elseif ($backup->missed->isNotEmpty())
    <div data-backup-notice="{{ $backup->missed->last()->format('Y-m-d') }}" hidden class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl border border-rule-strong bg-paper/60 px-5 py-3.5">
        <div class="min-w-0 flex-1 basis-60 text-sm leading-relaxed">
            <p class="font-bold">لم تُحفظ نسخة احتياطية يوم {{ $backup->missed->map($dayName)->join('، ويوم ') }}.</p>
            <p class="text-ink-muted">حُفظت بعدها نسخة كاملة يوم {{ $dayName($backup->last) }}، فبياناتك كلها محفوظة فيها.</p>
        </div>
        <button type="button" data-backup-notice-dismiss class="inline-flex h-11 items-center justify-center rounded-xl px-5 text-sm font-bold text-ink-muted transition hover:bg-white max-sm:w-full max-sm:bg-white">فهمت</button>
    </div>
@endif
