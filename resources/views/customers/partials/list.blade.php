{{-- The customer list, also returned alone to the live search --}}
@if ($customers->isEmpty())
    <div class="rounded-2xl border border-dashed border-rule-strong bg-white/60 px-6 {{ $close->isEmpty() ? 'py-12' : 'py-6' }} text-center">
        @if ($close->isEmpty())
            <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-paper text-ink-muted">
                <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="4" /><path d="M2 20c0-3.5 3-6 7-6s7 2.5 7 6" /><path d="M16 4a4 4 0 0 1 0 8M22 20c0-3-2-5.2-5-5.8" /></svg>
            </span>
        @endif

        @if ($search !== '')
            <p class="mt-4 text-lg font-bold">لا يوجد زبون يطابق «{{ $search }}»</p>
            <a href="{{ route('customers.create', ['name' => $search]) }}" class="mt-5 inline-flex h-12 items-center gap-2 rounded-xl border-2 border-brand px-5 font-bold text-brand transition hover:bg-brand-soft">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                إضافة «{{ $search }}» كزبون جديد
            </a>
        @elseif ($oneTime ?? false)
            <p class="mt-4 text-lg font-bold">لا يوجد زبائن لمرة واحدة</p>
            <p class="mt-1 text-ink-muted">يظهر هنا من يُسجَّل من «الزبون العابر» باسمه لأنه ترك غرضاً.</p>
        @else
            <p class="mt-4 text-lg font-bold">لا يوجد زبائن بعد</p>
            <p class="mt-1 text-ink-muted">أضف أول زبون لتبدأ تسجيل حساباته.</p>
        @endif
    </div>
@else
    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($customers as $customer)
            @include('customers.partials.list-item')
        @endforeach
    </ul>
@endif

{{-- Names a slip away from what was typed, so a wrong letter still finds them --}}
@if ($close->isNotEmpty())
    <h2 class="mb-3 mt-6 text-sm font-bold text-ink-muted">أسماء قريبة مما كتبت</h2>
    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($close as $customer)
            @include('customers.partials.list-item')
        @endforeach
    </ul>
@endif
