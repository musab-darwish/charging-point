@extends('layouts.app')

@section('title', 'التقارير')

@php
    $link = fn ($kind, $day) => route('reports.index', array_filter([
        'period' => $kind,
        'date' => $day->isFuture() || $day->isToday() ? null : $day->format('Y-m-d'),
    ]));
    $before = $period->comparison();
    $hasMovements = bccomp($report->work, '0', 2) > 0 || bccomp($report->paid, '0', 2) > 0;
    $debts = bccomp($report->debtChange, '0', 2);
    $kinds = ['week' => 'أسبوع', 'month' => 'شهر'];
    // Switching between week and month stays around the same days.
    $anchor = $period->isCurrent() ? today()->toImmutable() : $period->start;
@endphp

@section('content')
    <div class="space-y-6">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-bold text-ink-muted">التقارير</p>
                <h1 class="mt-0.5 text-3xl font-extrabold">{{ $period->label() }}</h1>
                @if ($period->isCurrent())
                    <p class="mt-1 text-sm text-ink-muted">حتى اليوم</p>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <nav aria-label="مدة التقرير" class="flex rounded-xl border border-rule-strong bg-white p-0.5">
                    @foreach ($kinds as $kind => $name)
                        <a href="{{ $link($kind, $anchor) }}" @if ($period->kind === $kind) aria-current="true" @endif
                            @class([
                                'inline-flex h-11 items-center rounded-[10px] px-5 font-bold transition',
                                'bg-brand text-white' => $period->kind === $kind,
                                'text-ink-muted hover:text-ink' => $period->kind !== $kind,
                            ])>{{ $name }}</a>
                    @endforeach
                </nav>

                <nav aria-label="التنقل بين الفترات" class="flex items-center gap-2">
                    @if ($hasPrevious)
                        <a href="{{ $link($period->kind, $period->previous()->start) }}" data-ahead aria-label="الفترة السابقة" title="الفترة السابقة"
                            class="flex size-12 items-center justify-center rounded-xl border border-rule-strong bg-white transition hover:bg-paper">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                        </a>
                    @else
                        <span aria-hidden="true" class="flex size-12 items-center justify-center rounded-xl border border-rule text-rule-strong">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
                        </span>
                    @endif

                    @if ($period->isCurrent())
                        <span aria-hidden="true" class="flex size-12 items-center justify-center rounded-xl border border-rule text-rule-strong">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6" /></svg>
                        </span>
                    @else
                        <a href="{{ $link($period->kind, $period->next()->start) }}" data-ahead aria-label="الفترة التالية" title="الفترة التالية"
                            class="flex size-12 items-center justify-center rounded-xl border border-rule-strong bg-white transition hover:bg-paper">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
                        </a>
                    @endif
                </nav>
            </div>
        </header>

        <dl class="stagger grid grid-cols-2 gap-3 lg:grid-cols-3">
            <div class="col-span-2 rounded-2xl border border-rule bg-white p-4 sm:col-span-1">
                <dt class="text-sm font-bold text-ink-muted">الشغل</dt>
                <dd class="mt-1 text-3xl font-extrabold tabular-nums">{{ $report->work }} <span class="text-base text-ink-muted">₪</span></dd>
                @if ($canCompare)
                    <dd class="mt-2 text-sm text-ink-muted">مقابل <span class="font-bold tabular-nums">{{ $report->workBefore }} ₪</span> {{ $before->label() }}</dd>
                @endif
            </div>

            <div class="col-span-2 rounded-2xl border border-rule bg-white p-4 sm:col-span-1">
                <dt class="text-sm font-bold text-ink-muted">المقبوض</dt>
                <dd class="mt-1 text-3xl font-extrabold tabular-nums text-credit">{{ $report->paid }} <span class="text-base">₪</span></dd>
                @if ($canCompare)
                    <dd class="mt-2 text-sm text-ink-muted">مقابل <span class="font-bold tabular-nums">{{ $report->paidBefore }} ₪</span> {{ $before->label() }}</dd>
                @endif
                <dd class="mt-2 border-t border-dashed border-rule pt-2 text-sm">
                    كاش <span class="font-bold tabular-nums">{{ $report->cash }} ₪</span>
                    · تحويل <span class="font-bold tabular-nums">{{ $report->transfers }} ₪</span>
                    @if (bccomp($report->awaiting, '0', 2) > 0)
                        <span class="block text-ink-muted">منها <span class="font-bold tabular-nums">{{ $report->awaiting }} ₪</span> لم يتأكد وصولها</span>
                    @endif
                </dd>
            </div>

            <div @class([
                'col-span-2 rounded-2xl border p-4 lg:col-span-1',
                'border-debit/25 bg-debit-soft/60' => $debts > 0,
                'border-credit/25 bg-credit-soft/60' => $debts < 0,
                'border-rule bg-white' => $debts === 0,
            ])>
                <dt class="text-sm font-bold text-ink-muted">{{ $debts > 0 ? 'زاد على الديون' : ($debts < 0 ? 'نقص من الديون' : 'الديون لم تتغيّر') }}</dt>
                <dd @class(['mt-1 text-3xl font-extrabold tabular-nums', 'text-debit' => $debts > 0, 'text-credit' => $debts < 0])>{{ ltrim($report->debtChange, '-') }} <span class="text-base">₪</span></dd>
                <dd class="mt-2 text-sm text-ink-muted">الفرق بين الشغل والمقبوض في هذه الفترة.</dd>
            </div>
        </dl>

        @if ($period->kind === 'month' && ($hasMovements || bccomp($report->expenses->total, '0', 2) > 0))
            @include('reports.partials.profit')
        @endif

        @if ($hasMovements)
            @include('reports.partials.days')

            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
                @include('reports.partials.categories')
                @include('reports.partials.top-items')
            </div>
        @else
            <div class="ledger-paper rounded-2xl border border-rule py-14 ps-14 pe-6 text-center">
                <p class="text-lg font-bold">لا شغل ولا دفعات في هذه الفترة</p>
                <p class="mt-1 text-ink-muted">سيظهر التقرير هنا عند تسجيل أول حركة.</p>
            </div>
        @endif
    </div>
@endsection
