{{-- v4.0.0 手机首页：数据由 Mobile\Home 复用 Dashboard::render() 透传，视图只做轻量入口 --}}
<div class="mobile-home space-y-5">
    <section class="rounded-2xl bg-gradient-to-br from-brand-600 via-brand-700 to-brand-900 px-5 py-5 text-white shadow-lg shadow-brand-900/20">
        <p class="text-sm font-medium text-brand-100">{{ \App\Support\CompanyBrand::appName() }} · 手机版</p>
        <h2 class="mt-1 text-xl font-bold tracking-tight">高频业务，随手就办</h2>
        <p class="mt-1 text-sm text-brand-100/90">{{ now()->format('Y-m-d') }} · v{{ config('version.app') }}</p>
    </section>

    {{-- 今日待办：沿用 Dashboard 已有待办数，不新增查询 --}}
    <a href="{{ route('dashboard') }}?desktop=1#today-todo"
       class="flex min-h-14 items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <flux:icon name="bell" class="h-6 w-6 shrink-0 text-brand-600 dark:text-brand-400" />
        <span class="min-w-0 flex-1 truncate text-base font-medium text-slate-800 dark:text-slate-100">
            @if (($arTodoCount ?? 0) > 0)
                今日待办 · {{ $arTodoCount }} 位客户待催款
            @else
                今日待办 · 暂无待催款客户
            @endif
        </span>
        <span class="shrink-0 text-base text-slate-400">›</span>
    </a>

    {{-- v5.3.0 库存速览：展示全部库存；拖动排序按 inventories.sort_order 落库，记账页「进出存」同步 --}}
    @php
        $inv = $stockList ?? collect();
        $outCount = $inv->filter(fn (array $i): bool => $i['level'] === 'out')->count();
        $lowCount = $inv->filter(fn (array $i): bool => $i['level'] === 'low')->count();
    @endphp
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <button type="button" wire:click="toggleStockCard" aria-expanded="{{ $stockCardOpen ? 'true' : 'false' }}"
                class="flex min-h-11 w-full items-center justify-between gap-2 px-4 py-3 text-left">
            <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                <span class="text-base font-semibold text-slate-900 dark:text-white">库存速览</span>
                <span class="text-sm text-slate-500 dark:text-slate-400">
                    缺货 <span class="font-semibold tabular-nums text-rose-600 dark:text-rose-400">{{ $outCount }}</span>
                    · 低库存 <span class="font-semibold tabular-nums text-amber-600 dark:text-amber-400">{{ $lowCount }}</span>
                </span>
            </span>
            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"
                 class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150 {{ $stockCardOpen ? 'rotate-180' : '' }}"><path d="m5 7.5 5 5 5-5"/></svg>
        </button>

        @if($stockCardOpen)
            <div class="border-t border-slate-100 px-4 py-2 dark:border-slate-700">
                @if($inv->isNotEmpty())
                    <p class="pt-1 pb-1 text-xs text-slate-400 dark:text-slate-500">长按 ≡ 上下拖动，可调整顺序（记账页「进出存」同步）</p>
                @endif
                <div data-stock-list>
                    @forelse($inv as $item)
                        @php
                            $levelClass = match ($item['level']) {
                                'out' => 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-100 dark:bg-rose-900/30 dark:text-rose-300 dark:ring-rose-800/40',
                                'low' => 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-100 dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-800/40',
                                default => 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-200 dark:bg-slate-700 dark:text-slate-300 dark:ring-slate-600',
                            };
                            $levelLabel = match ($item['level']) {
                                'out' => '缺货',
                                'low' => '偏低',
                                default => '正常',
                            };
                        @endphp
                        <div data-stock-row data-stock-id="{{ $item['id'] }}" class="flex min-h-11 items-center gap-2 border-b border-slate-100 py-1.5 last:border-b-0 dark:border-slate-700">
                            <button type="button" data-stock-drag-handle aria-label="拖动调整 {{ $item['name'] }} 排序" title="按住拖动排序"
                                    class="stock-drag-handle inline-flex h-11 w-7 shrink-0 cursor-grab items-center justify-center text-slate-400 active:cursor-grabbing dark:text-slate-500">
                                <svg aria-hidden="true" viewBox="0 0 10 16" fill="currentColor" class="h-4 w-2.5"><circle cx="2.5" cy="3" r="1.2"/><circle cx="7.5" cy="3" r="1.2"/><circle cx="2.5" cy="8" r="1.2"/><circle cx="7.5" cy="8" r="1.2"/><circle cx="2.5" cy="13" r="1.2"/><circle cx="7.5" cy="13" r="1.2"/></svg>
                            </button>
                            <span class="min-w-0 flex-1 truncate text-base text-slate-700 dark:text-slate-200" title="{{ $item['name'] }}">{{ $item['name'] }}</span>
                            <span class="shrink-0 text-sm font-semibold tabular-nums text-slate-700 dark:text-slate-200">{{ number_format($item['qty'], 1) }}{{ $item['unit'] ? ' ' . $item['unit'] : '' }}</span>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $levelClass }}">{{ $levelLabel }}</span>
                        </div>
                    @empty
                        <p class="py-3 text-sm text-slate-400">库存充足，暂无缺货或偏低项目。</p>
                    @endforelse
                </div>
                <a href="{{ route('mobile.ledger') }}#section-stock" class="flex min-h-11 items-center justify-end text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">查看全部 →</a>
            </div>
        @endif
    </section>

    <section>
        <h2 class="mb-3 text-base font-semibold text-slate-900 dark:text-white">常用入口</h2>
        <div class="grid grid-cols-2 gap-3">
            <a href="{{ route('mobile.ledger') }}#section-expense"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="currency-dollar" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">记一笔支出</span>
            </a>
            <a href="{{ route('mobile.documents') }}"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="document-plus" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">新建单据</span>
            </a>
            <a href="{{ route('mobile.products') }}"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="tag" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">查产品</span>
            </a>
            <a href="{{ route('mobile.customers') }}"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="user-group" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">查客户</span>
            </a>
        </div>
    </section>

    <p class="text-center text-sm text-slate-400 dark:text-slate-500">非高频功能请使用「电脑版」入口</p>
</div>
