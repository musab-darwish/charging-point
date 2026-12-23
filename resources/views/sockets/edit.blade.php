@extends('layouts.app')

@section('title', 'رسم المحل')

@php
    // A refused drawing comes back as it was sent.
    $drawing = old('map') ?? json_encode($map);
    $tool = 'inline-flex h-11 items-center justify-center rounded-xl border border-rule-strong bg-white px-4 font-bold transition hover:bg-paper active:scale-[.97] aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white';
    $field = 'h-11 rounded-xl border border-rule-strong bg-white px-3 font-bold transition focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15';
@endphp

@section('content')
    <div class="space-y-5" data-shop-editor data-grid="{{ $grid }}" data-drawn="{{ $drawing }}">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-3xl font-extrabold">رسم المحل</h1>
                <p class="mt-1 text-ink-muted">أضف المشتركات، ثم اسحبها ولفّها حتى يشبه الرسم محلك.</p>
            </div>
            <form method="POST" action="{{ route('sockets.update') }}" data-save-map data-submit-lock data-stay data-safe-again class="flex gap-3">
                @csrf
                @method('PUT')
                <input type="hidden" name="map">
                <a href="{{ route('sockets.index') }}" class="inline-flex h-12 flex-1 items-center justify-center rounded-xl border border-rule-strong bg-white px-5 font-bold transition hover:bg-paper sm:flex-none">رجوع</a>
                <button type="submit" class="h-12 flex-1 rounded-xl bg-brand px-6 font-bold text-white transition hover:bg-brand-deep active:scale-[.97] aria-busy:opacity-70 sm:flex-none">حفظ الرسم</button>
            </form>
        </header>

        <p data-editor-message role="alert" @unless ($errors->any()) hidden @endunless class="rounded-xl bg-debit-soft px-4 py-3 font-bold text-debit">{{ $errors->first() }}</p>

        {{-- Areas: floors, shelves, cabinets --}}
        <div class="flex flex-wrap items-center gap-2">
            <div data-area-tabs role="group" aria-label="أماكن المحل" class="flex flex-wrap gap-2"></div>
            <button type="button" data-add-area class="inline-flex h-11 items-center rounded-xl border-2 border-dashed border-rule-strong px-4 font-bold text-ink-muted transition hover:border-ink-muted hover:text-ink">+ مكان جديد</button>
        </div>

        <div class="flex flex-wrap items-end gap-x-6 gap-y-4 rounded-2xl border border-rule bg-white p-4">
            <div class="flex items-end gap-2">
                <label class="text-sm font-bold">اسم المكان
                    <input type="text" maxlength="40" autocomplete="off" data-area-name class="{{ $field }} mt-1 block w-44">
                </label>
                <button type="button" data-remove-area class="h-11 rounded-xl px-3 font-bold text-debit transition hover:bg-debit-soft">حذف المكان</button>
            </div>

            <form data-add-strip novalidate class="flex flex-wrap items-end gap-2">
                <label class="text-sm font-bold">حرف المشترك
                    <input type="text" maxlength="3" autocomplete="off" dir="ltr" placeholder="B" data-new-prefix class="{{ $field }} mt-1 block w-24 text-center uppercase">
                </label>
                <label class="text-sm font-bold">عدد الأباريز
                    <input type="text" inputmode="numeric" autocomplete="off" dir="ltr" value="6" data-new-count class="{{ $field }} mt-1 block w-24 text-center tabular-nums">
                </label>
                <label class="text-sm font-bold">الشكل
                    <select data-new-shape class="{{ $field }} mt-1 block w-32">
                        <option value="row">عرضي</option>
                        <option value="column">طولي</option>
                        <option value="double">على سطرين</option>
                    </select>
                </label>
                <button type="submit" class="h-11 rounded-xl bg-brand px-5 font-bold text-white transition hover:bg-brand-deep active:scale-[.97]">إضافة مشترك</button>
            </form>
        </div>

        {{-- Tools for the pressed strip. The height is kept, so the drawing doesn't jump. --}}
        <div data-tools-box class="min-h-65 rounded-2xl border border-rule bg-sheet p-3 sm:min-h-39">
            <p data-no-strip class="flex min-h-11 items-center px-1 text-ink-muted">اضغط على مشترك لتحريكه أو لفّه، أو على إبريز فيه لتوصيل مشترك آخر به.</p>
            <div data-strip-tools hidden class="flex flex-wrap items-center gap-2">
                <label class="flex items-center gap-2 text-sm font-bold">الحرف
                    <input type="text" maxlength="3" autocomplete="off" dir="ltr" data-strip-prefix class="{{ $field }} w-16 text-center uppercase">
                </label>
                <button type="button" data-branch-open class="h-11 rounded-xl bg-brand px-4 font-bold text-white transition hover:bg-brand-deep active:scale-[.97]"></button>
                <button type="button" data-tool="rotate" class="{{ $tool }}">لفّ</button>
                <button type="button" data-tool="reverse" class="{{ $tool }}">عكس الترقيم</button>
                <button type="button" data-tool="grow" class="{{ $tool }}">+ إبريز</button>
                <button type="button" data-tool="shrink" class="{{ $tool }}">− إبريز</button>
                <button type="button" data-tool="single" aria-pressed="false" class="{{ $tool }}">تحريك إبريز وحده</button>
                <button type="button" data-unplug hidden class="{{ $tool }}">فصل الكيبل</button>
                <button type="button" data-tool="remove" class="h-11 rounded-xl px-3 font-bold text-debit transition hover:bg-debit-soft">حذف المشترك</button>
                <p data-strip-info role="status" class="min-h-6 w-full px-1 text-sm font-bold text-ink-muted"></p>
            </div>
        </div>

        <div dir="ltr" data-canvas-scroll class="overflow-auto rounded-2xl border border-rule-strong bg-white">
            <div data-canvas class="relative" style="background-image: radial-gradient(circle, var(--color-rule-strong) 1px, transparent 1px); background-size: 3rem 3rem; background-position: -1.5rem -1.5rem"></div>
        </div>
        <p class="text-sm text-ink-muted">على اللابتوب تتحرك المشتركات بالأسهم أيضاً. لا يُحفظ شيء حتى تضغط «حفظ الرسم».</p>

        {{-- Plugging something into the pressed socket --}}
        <dialog data-branch-dialog aria-labelledby="branch-title" class="m-auto w-[min(100%-2rem,27rem)] overflow-visible bg-transparent p-0 text-ink backdrop:bg-ink/45">
            <form data-branch-form class="max-h-[calc(100dvh-2rem)] animate-drop overflow-y-auto rounded-3xl border border-rule bg-white p-6 shadow-2xl shadow-ink/25 sm:p-7">
                <div class="flex items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="branch-title" class="text-xl font-extrabold">توصيل مشترك</h2>
                        <p data-branch-where class="text-sm font-bold text-ink-muted"></p>
                    </div>
                    <button type="button" data-branch-close aria-label="إغلاق" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-paper">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                    </button>
                </div>

                <fieldset class="mt-5 space-y-2">
                    <legend class="sr-only">ما الذي يوصل به؟</legend>
                    @foreach ([
                        'adapter' => ['مثلث مباشرة على الإبريز', 'من عينين أو ثلاث، ويأخذ رقمه: 15-1 و15-2.'],
                        'cable' => ['مشترك جديد بكيبل', 'له حرفه، مثل: B1 وB2 وB3.'],
                        'drawn' => ['مشترك مرسوم من قبل', 'يبقى مكانه، ويظهر الكيبل بينهما.'],
                    ] as $value => [$title, $about])
                        <label class="flex min-h-13 cursor-pointer items-center gap-3 rounded-xl border-2 border-rule px-3.5 py-2 transition hover:border-brand/50 has-checked:border-brand has-checked:bg-brand-soft has-focus-visible:ring-4 has-focus-visible:ring-brand/15 [&[hidden]]:hidden">
                            <input type="radio" name="branch-kind" value="{{ $value }}" class="size-4.5 shrink-0 accent-brand">
                            <span><b>{{ $title }}</b><span class="block text-sm text-ink-muted">{{ $about }}</span></span>
                        </label>
                    @endforeach
                </fieldset>

                <div class="mt-4 grid grid-cols-3 gap-2">
                    <label data-for-kind="cable" class="text-sm font-bold">الحرف
                        <input id="branch-prefix" type="text" maxlength="3" autocomplete="off" dir="ltr" placeholder="B" class="{{ $field }} mt-1 block w-full text-center uppercase">
                    </label>
                    <label data-for-kind="adapter cable" class="text-sm font-bold">عدد الأباريز
                        <input id="branch-count" type="text" inputmode="numeric" autocomplete="off" dir="ltr" value="3" class="{{ $field }} mt-1 block w-full text-center tabular-nums">
                    </label>
                    <label data-for-kind="cable" class="text-sm font-bold">الشكل
                        <select id="branch-shape" class="{{ $field }} mt-1 block w-full">
                            <option value="row">عرضي</option>
                            <option value="column">طولي</option>
                            <option value="double">على سطرين</option>
                        </select>
                    </label>
                    <label data-for-kind="drawn" class="col-span-3 text-sm font-bold">أي مشترك؟
                        <select id="branch-strip" class="{{ $field }} mt-1 block w-full"></select>
                    </label>
                </div>
                @foreach (['branch-prefix', 'branch-count'] as $id)
                    <p data-error-for="{{ $id }}" hidden class="mt-2 text-sm font-medium text-debit"><span data-error-text></span></p>
                @endforeach

                <button type="submit" class="mt-5 h-12 w-full rounded-xl bg-brand font-bold text-white transition hover:bg-brand-deep active:scale-[.98]">توصيل</button>
            </form>
        </dialog>
    </div>
@endsection
