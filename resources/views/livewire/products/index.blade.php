<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">产品库</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">化学品 / 原料主数据 · 生成文件时可直接带出规格与单价</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <button wire:click="exportCsv" wire:loading.attr="disabled"
                    class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                <span wire:loading.remove>⬇ 导出 CSV</span>
                <span wire:loading>导出中…</span>
            </button>
            <a href="{{ route('products.create') }}"
               class="magnetic rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                + 新增产品
            </a>
        </div>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- 筛选 --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <input type="text" wire:model.live="search" placeholder="搜索名称 / 编号 / 规格 / 供应商"
               class="field-input w-72" wire:loading.class="opacity-60">
        <select wire:model.live="filterCategory" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部分类</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat }}">{{ $cat }}</option>
            @endforeach
        </select>
        <select wire:model.live="filterSeries" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部系列</option>
            @foreach ($seriesOptions as $seriesOption)
                <option value="{{ $seriesOption }}">{{ $seriesOption }}</option>
            @endforeach
        </select>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">编号</th>
                        <th class="px-4 py-3">产品名称</th>
                        <th class="px-4 py-3">分类</th>
                        <th class="px-4 py-3">系列</th>
                        <th class="px-4 py-3">规格</th>
                        <th class="px-4 py-3">单位</th>
                        <th class="px-4 py-3 text-right">标准售价</th>
                        <th class="px-4 py-3 text-right">成本价</th>
                        <th class="px-4 py-3">默认供应商</th>
                        <th class="px-4 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($products as $p)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ $p->code ?? '—' }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-800 dark:text-slate-100">
                                <a href="{{ route('products.show', $p->id) }}" class="hover:text-brand-600 dark:hover:text-brand-400">{{ $p->name }}</a>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $p->category ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $p->series ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $p->spec ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $p->unit ?? '—' }}</td>
                            <td class="px-4 py-3 text-right text-slate-800 dark:text-slate-100">{{ $p->price !== null ? '¥'.number_format($p->price,2) : '—' }}</td>
                            <td class="px-4 py-3 text-right text-slate-600 dark:text-slate-300">{{ $p->cost !== null ? '¥'.number_format($p->cost,2) : '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $p->supplier ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-3">
                                    <a href="{{ route('products.edit', $p->id) }}" class="text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                                    <button wire:click="delete({{ $p->id }})" wire:confirm="确定删除该产品？"
                                            class="text-rose-500 hover:text-rose-600">删除</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10">
                                <x-empty-state icon="tag" :cta="['url' => route('products.create'), 'label' => '+ 新增产品']">
                                    还没有产品档案。添加产品后，生成报价单 / 送货单 / 合同时可直接选择，自动带出规格与单价。
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">
            {{ $products->links() }}
        </div>
    </div>
</div>
