@php
    $names = \App\Models\PriceItem::CATEGORIES + ['freezing' => 'التجميد'];
    $highest = (float) ($report->categories->first() ?? 0);
@endphp

<section aria-labelledby="report-categories-title" class="animate-rise rounded-2xl border border-rule bg-white p-4 sm:p-5">
    <h2 id="report-categories-title" class="text-lg font-extrabold">الشغل حسب النوع</h2>

    @if ($report->categories->isEmpty())
        <p class="mt-3 text-ink-muted">لا شغل مسجّلاً في هذه الفترة.</p>
    @else
        <ul class="mt-4 space-y-4">
            @foreach ($report->categories as $category => $amount)
                <li>
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="font-bold">{{ $names[$category] ?? 'أخرى' }}</span>
                        <span class="tabular-nums"><b>{{ $amount }} ₪</b> <span class="text-sm text-ink-muted">({{ round((float) $amount / (float) $report->work * 100) }}%)</span></span>
                    </div>
                    <div aria-hidden="true" class="mt-1.5 h-2">
                        <div class="h-full rounded-e bg-brand" style="width: {{ \App\Support\ReportDay::height($amount, $highest) }}%"></div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
