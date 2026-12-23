@extends('layouts.app')

@section('title', 'المصاريف')

@php
    $link = fn ($day) => route('expenses.index', $day->isCurrentMonth() ? [] : ['month' => $day->format('Y-m')]);
    $highest = (float) ($totals->categories->first() ?? 0);
    $hasEquipment = bccomp($totals->equipment, '0', 2) > 0;
@endphp

@section('content')
    <div class="space-y-6">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-bold text-ink-muted">المصاريف</p>
                <h1 class="mt-0.5 text-3xl font-extrabold">{{ $period->label() }}</h1>
                @if ($period->isCurrent())
                    <p class="mt-1 text-sm text-ink-muted">حتى اليوم</p>
                @endif
            </div>

            <div class="flex items-center gap-3">
                <button type="button" data-open-expense
                    class="inline-flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-brand px-5 font-bold text-white transition duration-150 hover:bg-brand-deep active:scale-[.97] sm:flex-none">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                    تسجيل مصروف
                </button>

                <nav aria-label="التنقل بين الشهور" class="flex items-center gap-2">
                    <a href="{{ $link($period->previous()->start) }}" data-ahead aria-label="الشهر السابق" title="الشهر السابق"
                        class="flex size-12 items-center justify-center rounded-xl border border-rule-strong bg-white transition hover:bg-paper">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                    </a>
                    @if ($period->isCurrent())
                        <span aria-hidden="true" class="flex size-12 items-center justify-center rounded-xl border border-rule text-rule-strong">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6" /></svg>
                        </span>
                    @else
                        <a href="{{ $link($period->next()->start) }}" data-ahead aria-label="الشهر التالي" title="الشهر التالي"
                            class="flex size-12 items-center justify-center rounded-xl border border-rule-strong bg-white transition hover:bg-paper">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
                        </a>
                    @endif
                </nav>
            </div>
        </header>

        @if ($expenses->isEmpty())
            <div class="ledger-paper animate-rise rounded-2xl border border-rule py-14 ps-14 pe-6 text-center">
                <p class="text-lg font-bold">لا مصاريف مسجّلة في هذا الشهر</p>
                <p class="mt-1 text-ink-muted">سجّل كل مصروف عند دفعه، ليظهر الربح في التقرير الشهري.</p>
            </div>
        @else
            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
                <section aria-labelledby="expense-totals-title" class="animate-rise rounded-2xl border border-rule bg-white p-4 sm:p-5">
                    <h2 id="expense-totals-title" class="text-sm font-bold text-ink-muted">مجموع المصاريف</h2>
                    <p class="mt-1 text-3xl font-extrabold tabular-nums">{{ $totals->total }} <span class="text-base text-ink-muted">₪</span></p>
                    @if ($hasEquipment)
                        <p class="mt-1 text-sm text-ink-muted">منها <span class="font-bold tabular-nums">{{ $totals->equipment }} ₪</span> معدات لا تُطرح من ربح الشهر.</p>
                    @endif

                    @if ($totals->categories->isNotEmpty())
                        <ul class="mt-5 space-y-4 border-t border-dashed border-rule pt-4">
                            @foreach ($totals->categories as $category => $amount)
                                <li>
                                    <div class="flex items-baseline justify-between gap-3">
                                        <span class="font-bold">{{ \App\Models\Expense::CATEGORIES[$category] }}</span>
                                        <b class="shrink-0 tabular-nums">{{ $amount }} ₪</b>
                                    </div>
                                    <div aria-hidden="true" class="mt-1.5 h-2">
                                        <div class="h-full rounded-e bg-brand" style="width: {{ \App\Support\ReportDay::height($amount, $highest) }}%"></div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section aria-labelledby="expense-list-title" class="animate-rise overflow-hidden rounded-2xl border border-rule bg-white">
                    <h2 id="expense-list-title" class="border-b border-rule bg-sheet/60 px-4 py-3.5 text-lg font-extrabold sm:px-5">المصاريف المسجّلة</h2>
                    <ul class="divide-y divide-dashed divide-rule">
                        @foreach ($expenses as $expense)
                            <li class="flex items-center gap-3 px-4 py-3 sm:px-5">
                                <div class="min-w-0 flex-1">
                                    <p @class(['font-bold', 'text-ink-muted line-through' => $expense->isCancelled()])>{{ $expense->categoryName() }}</p>
                                    @if ($expense->note)
                                        <p @class(['text-sm wrap-anywhere', 'text-ink-muted line-through' => $expense->isCancelled()])>{{ $expense->note }}</p>
                                    @endif
                                    <p class="text-xs text-ink-muted">{{ $expense->spent_on->translatedFormat('l j F') }} · سجّله {{ $expense->user->name }}</p>
                                    @if ($expense->isCancelled())
                                        <p class="mt-0.5 text-sm font-medium text-debit wrap-anywhere">أُلغي: {{ $expense->cancel_reason }}</p>
                                    @endif
                                </div>

                                <span @class(['shrink-0 text-lg font-extrabold tabular-nums', 'text-ink-muted line-through' => $expense->isCancelled()])>{{ $expense->amount }} ₪</span>

                                @if ($expense->isCancelled())
                                    <span class="size-11 shrink-0" aria-hidden="true"></span>
                                @else
                                    <button type="button" aria-label="إلغاء مصروف {{ $expense->categoryName() }} بمبلغ {{ $expense->amount }} ₪" title="إلغاء المصروف"
                                        data-reverse="{{ json_encode(['id' => $expense->id, 'url' => route('expenses.cancel', $expense), 'label' => $expense->categoryName(), 'amount' => $expense->amount, 'transfer' => false]) }}"
                                        class="flex size-11 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-debit-soft hover:text-debit">
                                        <svg class="size-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                                    </button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>
        @endif

        @include('expenses.partials.record-dialog')
        @include('day.partials.reverse-dialog', [
            'reverseToken' => $cancelToken,
            'title' => 'إلغاء مصروف',
            'explanation' => 'لا يُحذف المصروف: يبقى ظاهراً مشطوباً مع سبب إلغائه، ولا يُحسب في المجموع ولا في الربح.',
            'reasons' => ['سُجّل بالخطأ', 'المبلغ خطأ', 'التاريخ خطأ', 'مكرّر'],
            'action' => 'إلغاء المصروف',
        ])
    </div>
@endsection
