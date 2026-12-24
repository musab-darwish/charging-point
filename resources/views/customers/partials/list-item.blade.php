{{-- One customer on the list --}}
<li>
    <a href="{{ route('customers.show', $customer) }}" class="group flex h-full items-center gap-4 rounded-2xl border border-rule bg-white p-4 transition duration-150 hover:-translate-y-0.5 hover:border-rule-strong hover:shadow-lg hover:shadow-ink/5">
        <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-paper text-lg font-bold text-brand transition group-hover:bg-brand group-hover:text-white">
            {{ mb_substr($customer->name, 0, 1) }}
        </span>

        <span class="min-w-0 flex-1">
            <span class="flex items-center gap-2">
                <span class="truncate text-lg font-bold">{{ $customer->name }}</span>
                @if ($customer->is_one_time && ! ($oneTime ?? false))
                    <x-one-time-badge />
                @endif
            </span>
            <span class="mt-0.5 block truncate text-sm text-ink-muted">
                @if ($customer->phone)
                    <span dir="ltr" class="tabular-nums">{{ $customer->phone_display }}</span>
                @else
                    بدون رقم
                @endif
                @if ($customer->notes)
                    <span class="mx-1 text-rule-strong">·</span>{{ $customer->notes }}
                @endif
            </span>
        </span>

        <svg class="size-5 shrink-0 text-rule-strong transition group-hover:-translate-x-1 group-hover:text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
    </a>
</li>
