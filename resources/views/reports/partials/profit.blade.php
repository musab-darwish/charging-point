{{-- The month's profit. Not shown for a week: a monthly bill would sink the week it was paid in. --}}
@php
    $expenses = $report->expenses;
    $month = $period->isCurrent() ? [] : ['month' => $period->start->format('Y-m')];
    $figures = [
        ['الربح', $report->profit, 'الشغل ناقص المصاريف، ومنه ما لم يدفعه الزبائن بعد.'],
        ['الباقي بيدك', $report->inHand, 'المقبوض ناقص كل ما دُفع، ومنه المعدات.'],
    ];
@endphp

<section aria-labelledby="report-profit-title" class="animate-rise rounded-2xl border border-rule bg-white p-4 sm:p-5">
    <div class="flex items-center justify-between gap-3">
        <h2 id="report-profit-title" class="text-lg font-extrabold">الربح بعد المصاريف</h2>
        <a href="{{ route('expenses.index', $month) }}" class="inline-flex h-11 items-center font-bold text-brand underline underline-offset-4">المصاريف</a>
    </div>

    @if (bccomp($expenses->total, '0', 2) === 0)
        <p class="mt-2 rounded-xl bg-sheet px-4 py-3 text-sm leading-relaxed text-ink-muted">لا مصاريف مسجّلة في هذا الشهر، فالأرقام أدناه أعلى من الحقيقة.</p>
    @else
        <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm text-ink-muted">
            <div class="flex gap-1.5"><dt>مصاريف التشغيل</dt><dd class="font-bold tabular-nums text-ink">{{ $expenses->running }} ₪</dd></div>
            @if (bccomp($expenses->equipment, '0', 2) > 0)
                <div class="flex gap-1.5"><dt>المعدات (لا تُطرح من الربح)</dt><dd class="font-bold tabular-nums text-ink">{{ $expenses->equipment }} ₪</dd></div>
            @endif
        </dl>
    @endif

    <dl class="mt-4 grid grid-cols-1 gap-4 border-t border-dashed border-rule pt-4 sm:grid-cols-2">
        @foreach ($figures as [$name, $amount, $meaning])
            <div>
                <dt class="text-sm font-bold text-ink-muted">{{ $name }}</dt>
                <dd @class(['mt-1 text-3xl font-extrabold tabular-nums', 'text-debit' => bccomp($amount, '0', 2) < 0])><span dir="ltr">{{ $amount }}</span> <span class="text-base">₪</span></dd>
                <dd class="mt-1 text-sm text-ink-muted">{{ $meaning }}</dd>
            </div>
        @endforeach
    </dl>
</section>
