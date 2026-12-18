@props([
    'url' => '#',
    'fileName' => '',
    'typeLabel' => '',
    'previewable' => false,
    'size' => null,
])

{{-- 通用「预览 + 下载」链接：客户证件与产品附件共用，预览走新窗口大图 / PDF 内嵌，无需先下载。 --}}
@php
    $displayName = $fileName !== '' ? $fileName : '未命名文件';
    $sizeText = is_numeric($size) ? round((float) $size / 1024, 1) . ' KB' : '';
@endphp

<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-4 py-2.5 dark:border-slate-700 dark:bg-slate-900/50">
    <div class="flex min-w-0 items-center gap-3">
        @if ($typeLabel !== '')
            <span class="inline-flex shrink-0 items-center text-xs font-bold text-brand-800 dark:text-brand-200 md:rounded-full md:bg-brand-50 md:px-2 md:py-0.5 md:font-semibold md:text-brand-700 dark:md:bg-brand-900/30 dark:md:text-brand-300">
                {{ $typeLabel }}
            </span>
        @endif
        <span class="truncate text-sm text-slate-700 dark:text-slate-200" title="{{ $displayName }}">{{ $displayName }}</span>
        @if ($sizeText !== '')
            <span class="shrink-0 text-xs text-slate-400">{{ $sizeText }}</span>
        @endif
    </div>
    <div class="flex shrink-0 items-center gap-3">
        @if ($previewable)
            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
               class="text-sm font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400"
               aria-label="预览 {{ $displayName }}">预览</a>
        @endif
        <a href="{{ $url }}" download="{{ $displayName }}"
           class="text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200"
           aria-label="下载 {{ $displayName }}">下载</a>
    </div>
</div>
