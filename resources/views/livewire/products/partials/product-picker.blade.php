{{-- 搜索式产品多选：无关键词只提示输入，避免上千产品一次铺满；已选产品以可移除标签呈现。 --}}
<div class="product-picker">
    <input type="text"
           wire:model.live.debounce.300ms="{{ $searchModel }}"
           placeholder="输入产品名 / 编号 / 系列搜索"
           autocomplete="off"
           class="field-input w-full"
           wire:loading.class="opacity-60">

    <div class="mt-2">
        <div class="field-label mb-1">已选产品（{{ count($chips) }}）</div>
        @if ($chips === [])
            <p class="text-xs text-slate-400 dark:text-slate-500">尚未选择产品</p>
        @else
            <div class="flex flex-wrap gap-2">
                @foreach ($chips as $chip)
                    <span class="inline-flex items-center gap-1.5 rounded-md bg-brand-50 px-2 py-1 text-xs font-medium text-brand-700 ring-1 ring-brand-100 dark:bg-brand-900/30 dark:text-brand-300 dark:ring-brand-800">
                        {{ $chip['label'] }}
                        <button type="button"
                                wire:click="{{ $removeMethod }}({{ $chip['id'] }})"
                                aria-label="移除 {{ $chip['label'] }}"
                                class="rounded px-0.5 text-brand-400 hover:bg-brand-100 hover:text-rose-600 dark:hover:bg-brand-900/60">
                            ×
                        </button>
                    </span>
                @endforeach
            </div>
        @endif
    </div>

    <div class="mt-2 max-h-52 overflow-y-auto rounded-lg border border-slate-100 bg-white p-1 dark:border-slate-700 dark:bg-slate-900/40">
        @if ($searchTerm === '')
            <p class="px-2 py-2 text-xs text-slate-400 dark:text-slate-500">输入关键词查找产品（支持名称 / 编号 / 系列）</p>
        @elseif ($options === [])
            <p class="px-2 py-2 text-xs text-slate-500 dark:text-slate-400">没有匹配的产品</p>
        @else
            @foreach ($options as $option)
                @php($selected = in_array((int) $option['id'], array_map('intval', $selectedIds), true))
                <button type="button"
                        wire:click="{{ $toggleMethod }}({{ $option['id'] }})"
                        aria-pressed="{{ $selected ? 'true' : 'false' }}"
                        class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition {{ $selected ? 'bg-brand-50 text-brand-700 dark:bg-brand-900/30 dark:text-brand-300' : 'text-slate-600 hover:bg-slate-50 hover:text-brand-700 dark:text-slate-300 dark:hover:bg-slate-800' }}">
                    <span class="min-w-0 truncate">{{ $option['label'] }}</span>
                    <span class="flex shrink-0 items-center gap-2">
                        @if ($option['code'] !== '')
                            <span class="text-xs font-normal text-slate-400">{{ $option['code'] }}</span>
                        @endif
                        <span class="text-xs font-semibold {{ $selected ? 'text-brand-600' : 'text-slate-400' }}">{{ $selected ? '已选' : '＋' }}</span>
                    </span>
                </button>
            @endforeach
        @endif
    </div>
</div>
