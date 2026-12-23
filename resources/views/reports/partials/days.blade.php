{{-- Work and payments day by day. The table below it lists the same numbers, with full-size links. --}}
@php
    $top = $report->chartTop();
    $count = $report->days->count();
    $weekly = $period->kind === 'week';
    $past = $report->days->reject(fn ($entry) => $entry->day->isFuture());
@endphp

<section aria-labelledby="report-days-title" class="animate-rise rounded-2xl border border-rule bg-white p-4 sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
        <h2 id="report-days-title" class="text-lg font-extrabold">يوماً بيوم</h2>
        <ul class="flex gap-4 text-sm font-bold text-ink-muted">
            <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-debit"></span> الشغل</li>
            <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm bg-credit"></span> المقبوض</li>
        </ul>
    </div>

    <div class="mt-6 flex gap-2">
        <div aria-hidden="true" class="flex h-52 shrink-0 flex-col justify-between text-xs leading-none tabular-nums text-ink-muted">
            <span class="-mt-1.5">{{ $top }} ₪</span>
            <span>{{ $top / 2 }}</span>
            <span class="-mb-1.5">0</span>
        </div>

        <div class="min-w-0 flex-1">
            <div class="relative h-52">
                <div aria-hidden="true" class="absolute inset-0 flex flex-col justify-between *:border-t *:border-rule"><span></span><span></span><span class="!border-rule-strong"></span></div>

                <ol class="relative flex h-full">
                    @foreach ($report->days as $index => $entry)
                        <li class="h-full min-w-0 flex-1">
                            @unless ($entry->day->isFuture())
                                <a href="{{ \App\Support\WorkDay::url($entry->day) }}"
                                    aria-label="{{ $entry->day->translatedFormat('l j F') }}: الشغل {{ $entry->work }} ₪، المقبوض {{ $entry->paid }} ₪"
                                    class="group relative flex h-full items-end justify-center gap-px rounded-t-lg transition hover:bg-paper/60 focus-visible:bg-paper/60 sm:gap-0.5">
                                    @foreach (['bg-debit' => $entry->work, 'bg-credit' => $entry->paid] as $color => $amount)
                                        <span class="{{ $color }} {{ $weekly ? 'max-w-6 rounded-t' : 'max-w-3 rounded-t-xs sm:rounded-t' }} w-2/5"
                                            style="height: {{ \App\Support\ReportDay::height($amount, $top) }}%"></span>
                                    @endforeach

                                    <span aria-hidden="true" @class([
                                        'pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-xl bg-ink px-3 py-2 text-start text-sm text-white group-hover:block group-focus-visible:block',
                                        'start-0' => $index < $count / 3,
                                        'end-0' => $index >= $count * 2 / 3,
                                        'start-1/2 translate-x-1/2' => $index >= $count / 3 && $index < $count * 2 / 3,
                                    ])>
                                        <span class="block text-white/70">{{ $entry->day->translatedFormat('l j F') }}</span>
                                        <span class="block"><b class="tabular-nums">{{ $entry->work }} ₪</b> شغل</span>
                                        <span class="block"><b class="tabular-nums">{{ $entry->paid }} ₪</b> مقبوض</span>
                                    </span>
                                </a>
                            @endunless
                        </li>
                    @endforeach
                </ol>
            </div>

            <div aria-hidden="true" class="mt-2 flex text-center text-xs tabular-nums text-ink-muted">
                @foreach ($report->days as $entry)
                    <span class="flex min-w-0 flex-1 justify-center">
                        @if ($weekly)
                            {{-- «الخميس» on a laptop, «خميس» on a phone, where seven full names collide --}}
                            <span><span class="max-sm:hidden">ال</span>{{ mb_substr($entry->day->translatedFormat('l'), 2) }}<span class="block">{{ $entry->day->day }}</span></span>
                        @elseif ($entry->day->day === 1 || $entry->day->day % 5 === 0)
                            <span class="whitespace-nowrap">{{ $entry->day->day }}</span>
                        @endif
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    <details class="group/days mt-4 border-t border-rule pt-2">
        <summary class="flex h-11 list-none items-center gap-2 rounded-xl font-bold text-brand [&::-webkit-details-marker]:hidden">
            <svg class="size-4 transition group-open/days:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
            الأرقام في جدول
        </summary>

        <table class="w-full tabular-nums">
            <thead class="text-sm text-ink-muted">
                <tr class="border-b border-rule">
                    <th scope="col" class="py-2 text-start font-bold">اليوم</th>
                    <th scope="col" class="py-2 text-end font-bold">الشغل</th>
                    <th scope="col" class="py-2 text-end font-bold">المقبوض</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-dashed divide-rule">
                @foreach ($past->reverse() as $entry)
                    <tr>
                        <th scope="row" class="text-start font-bold">
                            <a href="{{ \App\Support\WorkDay::url($entry->day) }}" class="flex min-h-11 items-center underline decoration-rule-strong underline-offset-4 transition hover:decoration-brand">{{ $entry->day->translatedFormat('l j F') }}</a>
                        </th>
                        <td class="text-end">{{ $entry->work }}</td>
                        <td class="text-end text-credit">{{ $entry->paid }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </details>
</section>
