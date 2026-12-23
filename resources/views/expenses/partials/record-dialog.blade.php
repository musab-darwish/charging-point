@php
    // Sent back after a refused form: reopen with what was typed.
    $reopen = $errors->hasAny(['amount', 'category', 'date', 'note']);
    $error = fn (string $key) => $reopen ? $errors->first($key) : null;
    // On an older month the day is left to choose, so nothing lands on today by mistake.
    $date = $reopen ? old('date') : ($period->isCurrent() ? today()->format('Y-m-d') : '');
    $errorIcon = '<svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7.5v5.5M12 16.5v.01" /></svg>';
@endphp

{{-- «تسجيل مصروف» (resources/js/behaviors/record-expense.js) --}}
<dialog aria-labelledby="record-expense-title" data-record-expense data-open-on-load="{{ $reopen ? 'true' : 'false' }}"
    class="m-auto w-[min(100%-2rem,30rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45">
    <form method="POST" action="{{ route('expenses.store') }}" data-submit-lock data-stay data-expense-form
        class="max-h-[calc(100dvh-2rem)] animate-drop overflow-y-auto rounded-3xl border border-rule bg-white p-6 shadow-2xl shadow-ink/25 sm:p-7">
        @csrf
        <input type="hidden" name="form_token" value="{{ $expenseToken }}">

        <div class="flex items-center gap-3">
            <div class="min-w-0 flex-1">
                <h2 id="record-expense-title" class="text-xl font-extrabold">تسجيل مصروف</h2>
                <p class="text-sm text-ink-muted">ما دفعته نقطة الشحن، لا سحبك الشخصي.</p>
            </div>
            <button type="button" data-expense-cancel aria-label="إغلاق" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-paper">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
        </div>

        <label for="expense-amount" class="mb-1.5 mt-5 block text-sm font-bold">المبلغ</label>
        <div class="relative" dir="ltr">
            <input id="expense-amount" name="amount" type="text" inputmode="decimal" autocomplete="off" value="{{ $reopen ? old('amount') : '' }}"
                @if ($error('amount')) aria-invalid="true" @endif
                class="block h-16 w-full rounded-xl border border-rule-strong bg-white ps-4 pe-12 text-end text-3xl font-extrabold tabular-nums transition focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15 aria-invalid:border-debit aria-invalid:focus:border-debit aria-invalid:focus:ring-debit/15">
            <span class="pointer-events-none absolute inset-y-0 end-4 flex items-center text-xl font-bold text-ink-muted">₪</span>
        </div>
        <p data-error-for="expense-amount" @unless ($error('amount')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('amount') }}</span></p>

        <fieldset id="expense-category" data-error-group="expense-category" tabindex="-1" class="mt-5 outline-none">
            <legend class="mb-1.5 block text-sm font-bold">النوع</legend>
            <div class="grid grid-cols-2 gap-2">
                @foreach (\App\Models\Expense::CATEGORIES as $category => $name)
                    <label class="flex min-h-12 cursor-pointer items-center gap-2 rounded-xl border-2 border-rule px-3 py-2 transition hover:border-brand/50 has-checked:border-brand has-checked:bg-brand-soft has-focus-visible:ring-4 has-focus-visible:ring-brand/15">
                        <input type="radio" name="category" value="{{ $category }}" data-expense-category @checked($reopen && old('category') === $category) class="size-4.5 shrink-0 accent-brand">
                        <span class="text-sm font-bold">{{ $name }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <p data-error-for="expense-category" @unless ($error('category')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('category') }}</span></p>

        <label for="expense-date" class="mb-1.5 mt-5 block text-sm font-bold">التاريخ</label>
        <input id="expense-date" name="date" type="date" max="{{ today()->format('Y-m-d') }}" value="{{ $date }}"
            @if ($error('date')) aria-invalid="true" @endif
            class="block h-12 w-full rounded-xl border border-rule-strong bg-white px-3 font-bold tabular-nums transition focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15 aria-invalid:border-debit">
        <p data-error-for="expense-date" @unless ($error('date')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('date') }}</span></p>

        <label for="expense-note" class="mb-1.5 mt-5 block text-sm font-bold">ملاحظة <span class="font-medium text-ink-muted">(اختياري)</span></label>
        <input id="expense-note" name="note" type="text" autocomplete="off" maxlength="150" value="{{ $reopen ? old('note') : '' }}"
            @if ($error('note')) aria-invalid="true" @endif
            class="block h-12 w-full rounded-xl border border-rule-strong bg-white px-4 transition focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15 aria-invalid:border-debit">
        <p data-error-for="expense-note" @unless ($error('note')) hidden @endunless class="mt-2 flex items-center gap-1.5 text-sm font-medium text-debit">{!! $errorIcon !!}<span data-error-text>{{ $error('note') }}</span></p>

        <div class="mt-6 grid grid-cols-2 gap-3">
            <button type="button" data-expense-cancel class="inline-flex h-12 items-center justify-center rounded-xl border-2 border-rule-strong font-bold transition hover:bg-paper active:scale-[.97]">إلغاء</button>
            <button type="submit" class="group inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-brand font-bold text-white transition hover:bg-brand-deep active:scale-[.97] aria-busy:opacity-80">
                <svg class="hidden size-5 animate-spin-fast group-aria-busy:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>
                تسجيل المصروف
            </button>
        </div>
    </form>
</dialog>
