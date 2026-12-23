<section aria-labelledby="report-items-title" class="animate-rise rounded-2xl border border-rule bg-white p-4 sm:p-5">
    <h2 id="report-items-title" class="text-lg font-extrabold">أكثر الأصناف دخلاً</h2>

    @if ($topItems->isEmpty())
        <p class="mt-3 text-ink-muted">لا أصناف مسجّلة في هذه الفترة.</p>
    @else
        <ol class="mt-2 divide-y divide-dashed divide-rule">
            @foreach ($topItems as $item)
                <li class="flex items-center gap-3 py-3">
                    <span aria-hidden="true" class="w-5 shrink-0 text-center font-bold tabular-nums text-ink-muted">{{ $loop->iteration }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block wrap-break-word font-bold">{{ $itemNames[$item->price_item_id] }}</span>
                        <span class="block text-sm tabular-nums text-ink-muted">العدد {{ (int) $item->times }}</span>
                    </span>
                    <span class="shrink-0 text-end font-extrabold tabular-nums">{{ number_format((float) $item->total, 2, '.', '') }} ₪</span>
                </li>
            @endforeach
        </ol>
    @endif
</section>
