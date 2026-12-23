@if (bccomp($due, '0', 2) > 0)
    <span class="shrink-0 font-bold tabular-nums text-debit">{{ $due }} ₪</span>
@else
    <span class="shrink-0 text-sm font-bold text-credit">مدفوع</span>
@endif
