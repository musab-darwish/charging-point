@extends('layouts.app')

@section('title', 'دمج '.$customer->name)

@php
    $sign = bccomp($balance, '0', 2);
    $amount = ltrim($balance, '-');
    $counts = array_filter([
        $movements ? trans_choice('{1} حركة واحدة|{2} حركتان|[3,10] :count حركات|[11,*] :count حركة', $movements) : null,
        $freezerItems ? trans_choice('{1} غرض في الفريزر|{2} غرضان في الفريزر|[3,10] :count أغراض في الفريزر|[11,*] :count غرضاً في الفريزر', $freezerItems) : null,
    ]);
    $likelyData = fn ($other) => json_encode(['id' => $other->id, 'name' => $other->name, 'phone' => $other->phone_display, 'balance' => $other->balance(), 'oneTime' => $other->is_one_time]);
@endphp

@section('content')
    <div class="mx-auto max-w-2xl space-y-6">
        <header>
            <a href="{{ route('customers.show', $customer) }}" class="inline-flex h-11 items-center gap-1.5 text-sm font-bold text-ink-muted transition hover:text-ink">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                حساب {{ $customer->name }}
            </a>
            <h1 class="text-3xl font-extrabold">دمج مع زبون آخر</h1>
            <p class="mt-2 text-ink-muted">للزبون المسجّل باسمين: ينتقل كل ما على الاسم الخاطئ إلى الاسم الصحيح، فيصير حساباً واحداً.</p>
        </header>

        {{-- Merging twice does nothing: the second time leads to who they are now (routes/web.php) --}}
        <form method="POST" action="{{ route('customers.merge', $customer) }}" data-merge-form data-submit-lock data-stay data-safe-again
            data-merge='{{ json_encode(['name' => $customer->name, 'phone' => $customer->phone_display, 'balance' => $balance]) }}'
            data-confirm-title="دمج الزبونين؟" data-confirm="" data-confirm-action="دمج"
            class="animate-rise rounded-2xl border border-rule bg-white p-5 sm:p-7">
            @csrf
            <input type="hidden" name="into_id" data-customer-id>
            <input type="hidden" data-new-customer>

            <h2 class="text-sm font-bold text-ink-muted">الاسم الخاطئ، وسيختفي</h2>
            <div class="mt-2 flex items-center gap-3 rounded-xl border-2 border-debit/25 bg-debit-soft/50 px-3 py-2">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-debit text-base font-bold text-white">{{ mb_substr($customer->name, 0, 1) }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-lg font-bold">{{ $customer->name }}</p>
                    <p class="text-xs font-medium text-ink-muted">{{ $counts ? implode('، ', $counts) : 'لا شيء مسجّل عليه' }}</p>
                </div>
                <p class="shrink-0 text-sm font-bold tabular-nums {{ $sign > 0 ? 'text-debit' : ($sign < 0 ? 'text-credit' : 'text-ink-muted') }}">
                    {{ $sign > 0 ? 'عليه '.$amount.' ₪' : ($sign < 0 ? 'له '.$amount.' ₪' : 'مسكّر') }}
                </p>
            </div>

            <svg class="mx-auto my-3 size-6 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v16M6 14l6 6 6-6" /></svg>

            <h2 class="mb-2 text-sm font-bold text-ink-muted">الاسم الصحيح، وسيبقى</h2>
            @include('partials.customer-picker', ['pickerId' => 'merge', 'next' => '[data-merge-submit]', 'existingOnly' => true, 'without' => $customer->id])

            @if ($likely->isNotEmpty())
                <div data-merge-likely class="mt-3 flex flex-wrap items-center gap-1.5">
                    @foreach ($likely as $other)
                        <button type="button" data-merge-pick='{{ $likelyData($other) }}'
                            class="inline-flex h-11 max-w-full items-center rounded-lg border border-rule-strong px-3 text-sm font-bold transition hover:bg-paper active:scale-[.97]"><span class="truncate">{{ $other->name }}</span></button>
                    @endforeach
                </div>
            @endif

            @error('into_id')
                <p role="alert" class="mt-2 text-sm font-medium text-debit">{{ $message }}</p>
            @enderror

            {{-- What will be left, filled in once the right name is chosen --}}
            <div data-merge-preview hidden aria-live="polite" class="mt-6 border-t border-rule pt-5">
                <p class="flex flex-wrap items-baseline justify-between gap-x-4">
                    <span class="font-bold">رصيد <span data-merge-into></span> بعد الدمج</span>
                    <span data-merge-balance class="border-b-4 border-double border-debit text-2xl font-extrabold tabular-nums"></span>
                </p>
                <ul class="mt-4 list-disc space-y-1 ps-5 text-sm leading-relaxed text-ink-muted">
                    <li>ينتقل الشغل والدفعات والأغراض والأجهزة كما هي: بمبالغها وتواريخها ومن سجّلها.</li>
                    <li>الحركات الملغاة تنتقل أيضاً، وتبقى مشطوبة في كشف الحساب.</li>
                    <li data-merge-phone hidden></li>
                    <li class="font-bold text-debit">لا يمكن التراجع عن الدمج.</li>
                </ul>
            </div>

            <div class="mt-6 flex flex-col-reverse gap-3 border-t border-rule pt-5 sm:flex-row">
                <x-button data-merge-submit disabled class="sm:min-w-44" loading="جارٍ الدمج…">دمج الزبونين</x-button>
                <a href="{{ route('customers.show', $customer) }}" class="inline-flex h-13 items-center justify-center rounded-xl px-5 font-bold text-ink transition hover:bg-paper">إلغاء</a>
            </div>
        </form>
    </div>
@endsection
