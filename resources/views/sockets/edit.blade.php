@extends('layouts.app')

@section('title', 'رسم المحل')

@php
    // A refused drawing comes back as it was sent.
    $drawing = old('map') ?? json_encode($map);
    $tool = 'inline-flex h-11 items-center justify-center rounded-xl border border-rule-strong bg-white px-4 font-bold transition hover:bg-paper active:scale-[.97] aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white';
    $field = 'h-11 rounded-xl border border-rule-strong bg-white px-3 font-bold transition focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15';
@endphp

@section('content')
    <div class="space-y-5" data-shop-editor data-grid="{{ $grid }}" data-map="{{ $drawing }}">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-3xl font-extrabold">رسم المحل</h1>
                <p class="mt-1 text-ink-muted">أضف المشتركات، ثم اسحبها ولفّها حتى يشبه الرسم محلك.</p>
            </div>
            <form method="POST" action="{{ route('sockets.update') }}" data-save-map data-submit-lock class="flex gap-3">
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
        <div class="min-h-24 rounded-2xl border border-rule bg-sheet p-3 sm:min-h-17">
            <p data-no-strip class="flex min-h-11 items-center px-1 text-ink-muted">اضغط على مشترك لتحريكه أو لفّه أو تغييره.</p>
            <div data-strip-tools hidden class="flex flex-wrap items-center gap-2">
                <label class="flex items-center gap-2 text-sm font-bold">الحرف
                    <input type="text" maxlength="3" autocomplete="off" dir="ltr" data-strip-prefix class="{{ $field }} w-16 text-center uppercase">
                </label>
                <button type="button" data-tool="rotate" class="{{ $tool }}">لفّ</button>
                <button type="button" data-tool="reverse" class="{{ $tool }}">عكس الترقيم</button>
                <button type="button" data-tool="grow" class="{{ $tool }}">+ إبريز</button>
                <button type="button" data-tool="shrink" class="{{ $tool }}">− إبريز</button>
                <button type="button" data-tool="single" aria-pressed="false" class="{{ $tool }}">تحريك إبريز وحده</button>
                <button type="button" data-tool="remove" class="h-11 rounded-xl px-3 font-bold text-debit transition hover:bg-debit-soft">حذف المشترك</button>
            </div>
        </div>

        <div dir="ltr" data-canvas-scroll class="overflow-auto rounded-2xl border border-rule-strong bg-white">
            <div data-canvas class="relative" style="background-image: radial-gradient(circle, var(--color-rule-strong) 1px, transparent 1px); background-size: 3rem 3rem; background-position: -1.5rem -1.5rem"></div>
        </div>
        <p class="text-sm text-ink-muted">على اللابتوب تتحرك المشتركات بالأسهم أيضاً. لا يُحفظ شيء حتى تضغط «حفظ الرسم».</p>
    </div>
@endsection
