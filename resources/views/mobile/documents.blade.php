@extends('layouts.mobile')

@section('title', '开单 · ' . \App\Support\CompanyBrand::appName())
@section('header', '开单')

@section('content')
    {{-- v4.0.0 手机开单：手机专属类型大卡入口 + 复用现有 Documents 组件列表 --}}
    <div class="mobile-documents space-y-5">
        <section>
            <h2 class="mb-3 text-base font-semibold text-slate-900 dark:text-white">新建单据</h2>
            <div class="grid grid-cols-1 gap-3">
                @foreach (config('document_types.types', []) as $key => $type)
                    @if ($type['enabled'] ?? false)
                        <a href="{{ route('mobile.documents.create', $key) }}"
                           class="flex min-h-16 items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-600/10 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
                                <flux:icon name="{{ $type['icon'] }}" class="h-6 w-6" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-base font-semibold text-slate-900 dark:text-white">{{ $type['label'] }}</span>
                                <span class="block truncate text-sm text-slate-500 dark:text-slate-400">{{ $type['description'] ?? '' }}</span>
                            </span>
                            <span class="shrink-0 text-xl text-brand-600 dark:text-brand-400">＋</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </section>

        <section>
            <h2 class="mb-3 text-base font-semibold text-slate-900 dark:text-white">最近单据</h2>
            {{-- 组件内部类型卡在手机端由上方专属入口替代，列表与筛选逻辑完全复用 --}}
            <livewire:documents />
        </section>
    </div>
@endsection
