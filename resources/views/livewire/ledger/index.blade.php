<div>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">记账管理</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">支出优先 · 进 / 出 / 存同表 · 收入与应收在财务报表</p>
        </div>
    </div>

    {{-- v3.3.0：手机上三个高频区块单独成段，提供锚点直达，避免一屏塞满 --}}
    <nav class="mb-4 flex flex-wrap gap-2.5 md:hidden" aria-label="记账分区导航">
        <a href="#section-expense" class="inline-flex min-h-11 items-center rounded-xl border border-brand-200 bg-brand-50 px-4 text-sm font-semibold text-brand-700 dark:border-brand-800 dark:bg-brand-900/30 dark:text-brand-300">记一笔支出</a>
        <a href="#section-quick-items" class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">常用项目</a>
        <a href="#section-stock" class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">进出存</a>
    </nav>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    @php
        $isChemical = $exp_category === \App\Models\PurchaseRecord::CATEGORY_RAW_MATERIAL;
    @endphp

    {{-- 区块 1：记一笔支出（首屏最上方、最大最醒目） --}}
    <section id="section-expense" class="mb-5 overflow-hidden rounded-2xl border md:border-2 border-brand-200 bg-white shadow-sm dark:border-brand-800 dark:bg-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-brand-100 bg-brand-50/60 px-3 py-3 md:px-5 md:py-4 dark:border-slate-700 dark:bg-brand-900/10">
            <div>
                <h3 class="text-base md:text-lg font-bold text-slate-900 dark:text-white">记一笔支出</h3>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">点一下常用项目 → 填金额 → 完成；勾了入库的项目会自动入库</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" wire:click="$set('expenseFormOpen', true)" class="inline-flex min-h-11 items-center rounded-xl bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700 md:hidden dark:hover:bg-brand-500">+ 记一笔支出</button>
                <button wire:click="exportExpenseCsv" wire:loading.attr="disabled" class="act-pill act-pill-neutral">
                    <span wire:loading.remove>⬇ 导出</span><span wire:loading>导出中…</span>
                </button>
            </div>
        </div>

        <div class="p-3 md:p-5">
            {{-- 常用项目快捷按钮：v1.6.0 按「化学品 / 日常项目」分组；v3.0.0 删除分组内新建入口，只留下方统一「＋新建项目」 --}}
            @php
                $chemicalItems = [];
                $dailyItems = [];
                foreach ($quickItems as $key => $item) {
                    if (($item['category'] ?? '') === \App\Models\PurchaseRecord::CATEGORY_RAW_MATERIAL) {
                        $chemicalItems[$key] = $item;
                    } else {
                        $dailyItems[$key] = $item;
                    }
                }
                $quickGroups = [
                    [
                        'title' => '化学品',
                        'hint' => '原材料化学品 · 自动入库',
                        'items' => $chemicalItems,
                    ],
                    [
                        'title' => '日常项目',
                        'hint' => '房租 / 水电 / 日常用品',
                        'items' => $dailyItems,
                    ],
                ];
                $newItemButtonClass = 'magnetic inline-flex min-h-11 shrink-0 items-center gap-1 rounded-xl border border-brand-600 bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-400 dark:border-brand-500 dark:bg-brand-600 dark:hover:bg-brand-500';
            @endphp
            <div id="section-quick-items" class="mb-4 space-y-2.5 scroll-mt-4" role="group" aria-label="常用支出项目">
                @foreach($quickGroups as $group)
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="shrink-0 rounded-lg bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300" title="{{ $group['hint'] }}">{{ $group['title'] }}</span>
                        @foreach($group['items'] as $key => $item)
                            <button type="button" wire:click="selectQuickItem('{{ $key }}')"
                                    class="magnetic inline-flex min-h-11 items-center rounded-xl border px-3 py-2 text-left text-sm font-medium transition focus:outline-none focus:ring-2 focus:ring-brand-500 {{ $selectedQuickItem === $key ? 'border-brand-600 bg-brand-600 text-white shadow-sm dark:border-brand-500' : 'border-slate-200 bg-white text-slate-700 hover:border-brand-300 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-700/40 dark:text-slate-200 dark:hover:border-brand-600' }}">
                                <span>{{ $item['label'] ?? $key }}</span>
                                @if(!empty($item['category_label']))
                                    <span class="ml-1 text-xs opacity-75">{{ $item['category_label'] }}</span>
                                @endif
                                @if(!empty($item['inventory']))
                                    <span class="ml-1 text-xs opacity-75">·入库</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                @endforeach
                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                    <button type="button" wire:click="openNewQuickItem" class="{{ $newItemButtonClass }}">
                        <span class="text-base leading-none">＋</span>新建项目
                    </button>
                    @if(empty($quickItems))
                        <span class="text-xs text-slate-400">暂无常用项目，可直接手填项目名记账。</span>
                    @endif
                </div>
            </div>

            {{-- v5.2.0：表单与支出明细同一折叠区；快捷项组保持在折叠区外，手机首屏可见 --}}
            @if($expenseFormOpen)
            <form wire:submit.prevent="submitExpense" class="space-y-3">
                {{-- v1.6.0：单位「下拉建议 + 手动输入」共用一个原生 datalist，普通项与化学品均可手填 --}}
                <datalist id="ledger-unit-suggestions">
                    @foreach($units as $unit)
                        <option value="{{ $unit }}"></option>
                    @endforeach
                </datalist>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="field-label">日期</label>
                        <input type="date" class="field-input" wire:model="exp_date">
                        @error('exp_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label">项目 / 品名</label>
                        <input class="field-input" wire:model="exp_product" placeholder="如：房租 / 硫酸">
                        @error('exp_product') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    @if($isChemical)
                        <div>
                            <label class="field-label">数量</label>
                            <input class="field-input" wire:model.live="exp_qty" inputmode="decimal" placeholder="0">
                            @error('exp_qty') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="field-label">单位 <span class="text-xs font-normal text-slate-400">下拉选或手填，可改</span></label>
                            <input class="field-input" list="ledger-unit-suggestions" wire:model="exp_unit" placeholder="公斤 / 升 / 桶 / 瓶">
                        </div>
                        <div>
                            <label class="field-label">单价</label>
                            <input class="field-input" wire:model.live="exp_price" inputmode="decimal" placeholder="0.00">
                            @error('exp_price') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    @else
                        <div>
                            <label class="field-label">数量 <span class="text-xs font-normal text-slate-400">默认 1</span></label>
                            <input class="field-input" wire:model="exp_qty" inputmode="decimal" placeholder="1">
                            @error('exp_qty') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="field-label">单位 <span class="text-xs font-normal text-slate-400">按项目建议，可手填</span></label>
                            <input class="field-input" list="ledger-unit-suggestions" wire:model="exp_unit" placeholder="月 / 个（可手填）">
                        </div>
                    @endif

                    <div class="{{ $isChemical ? 'sm:col-span-2' : '' }}">
                        <label class="field-label">
                            金额（元）
                            <span class="ml-1 text-xs font-normal text-slate-400">{{ $isChemical ? '数量 × 单价，可手动修改' : '必填' }}</span>
                        </label>
                        <input class="field-input text-lg font-semibold" wire:model.live="exp_amount" inputmode="decimal" placeholder="0.00">
                        @error('exp_amount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">记一笔支出</button>
                    <span class="text-xs text-slate-400">日期默认今天可改；普通项目数量默认 1、单位按项目建议（房租「月」/ 日常「个」）且可手填，金额必填且不按数量计价；无单价输入。</span>
                    <button type="button" wire:click="$set('expenseFormOpen', false)" class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 px-4 text-sm font-medium text-slate-600 md:hidden dark:border-slate-600 dark:text-slate-300">收起</button>
                </div>
            </form>
            @endif
        </div>

        {{-- v5.8.0：支出明细头部新增日期 + 类别筛选（保留最近 50 条上限并显示总条数） --}}
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-3 py-2.5 md:px-5 dark:border-slate-700">
            <div class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                支出明细
                <span class="ml-1 font-normal text-slate-400">共 {{ $expensesTotal ?? count($expenses) }} 条</span>
                @if(($expensesTotal ?? 0) > 50)
                    <span class="ml-1 font-normal text-slate-400">· 显示最近 50 条</span>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                <span>日期</span>
                <input type="date" wire:model.live="filterFrom" class="field-input w-auto py-1.5">
                <span>至</span>
                <input type="date" wire:model.live="filterTo" class="field-input w-auto py-1.5">
                <select wire:model.live="filterCategory" class="field-input w-auto max-w-[9rem] truncate py-1.5">
                    <option value="">全部类别</option>
                    @foreach(\App\Models\PurchaseRecord::$categoryLabels as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @if($filterFrom || $filterTo || $filterCategory)
                    <button wire:click="$set('filterFrom',''); $set('filterTo',''); $set('filterCategory','')" class="text-xs text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">清除筛选</button>
                @endif
            </div>
        </div>

        {{-- 支出明细：v5.3.0 起始终显示（手机紧凑单行：品名 / 数量 / 日期（仅年月日）/ 删除） --}}
        <div class="overflow-x-auto border-t border-slate-100 dark:border-slate-700">
            <table class="block w-full min-w-0 text-left text-sm md:table md:min-w-[720px]">
                <thead class="sticky top-0 z-10 hidden bg-slate-50 text-xs uppercase tracking-wide text-slate-500 md:table-header-group dark:bg-slate-700/40 dark:text-slate-400"><tr><th class="px-5 py-3">日期</th><th class="px-5 py-3">类别</th><th class="px-5 py-3">项目</th><th class="px-5 py-3">数量</th><th class="px-5 py-3">金额</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="block divide-y divide-slate-100 md:table-row-group dark:divide-slate-700">
                    @forelse($expenses as $e)
                        <tr class="flex flex-wrap items-center gap-x-2 border-b border-slate-100 px-3 py-1.5 hover:bg-slate-50 md:table-row md:border-0 md:p-0 dark:border-slate-700 dark:hover:bg-slate-700/30">
                            <td class="hidden px-0 py-0 text-slate-500 md:table-cell md:px-5 md:py-3">{{ $e->record_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-5 md:py-3">{{ $e->categoryLabel() }}</td>
                            <td class="order-1 min-w-0 flex-1 px-0 py-0 text-slate-700 md:order-none md:table-cell md:px-5 md:py-3 dark:text-slate-200"><span class="block truncate" title="{{ $e->product_name }}">{{ $e->product_name }}</span></td>
                            <td class="order-2 shrink-0 px-0 py-0 text-xs text-slate-500 md:order-none md:table-cell md:px-5 md:py-3 md:text-sm dark:text-slate-400">
                                <span class="md:hidden">@if((float) $e->qty > 0){{ $e->qty }}@if($e->unit) {{ $e->unit }}@endif@endif</span>
                                <span class="hidden md:inline">@if($e->category === \App\Models\PurchaseRecord::CATEGORY_RAW_MATERIAL){{ $e->qty }} {{ $e->unit }}@elseif((float) $e->qty > 0){{ $e->qty }}@if($e->unit) {{ $e->unit }}@endif@else — @endif</span>
                            </td>
                            <td class="order-3 shrink-0 px-0 py-0 text-[11px] tabular-nums text-slate-400 md:hidden">{{ $e->record_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="hidden px-0 py-0 font-medium text-slate-800 md:table-cell md:px-5 md:py-3 dark:text-slate-100">¥{{ number_format($e->total,2) }}</td>
                            <td class="order-4 shrink-0 px-0 py-0 md:order-none md:table-cell md:px-5 md:py-3"><div class="flex items-center justify-end gap-1"><button type="button" wire:click="openEditExpense({{ $e->id }})" aria-label="编辑记录" class="act-pill act-pill-icon act-pill-neutral"><svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13.5 13.5 4l2.5 2.5L6.5 16H4v-2.5Z"/></svg></button><button wire:click="deleteExpense({{ $e->id }})" wire:confirm="删除该记录？" aria-label="删除记录" class="act-pill act-pill-icon act-pill-danger"><svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 6h12M8 6V4h4v2M6 6l1 10h6l1-10"/></svg></button></div></td>
                        </tr>
                    @empty
                        <tr class="block md:table-row"><td colspan="6" class="block px-5 py-6 text-center text-sm text-slate-400 md:table-cell">暂无支出记录</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- 区块 2：进 / 出 / 存合并表（R4）：库存余量横条 + 领料折叠区合为一张表 --}}
    <section id="section-stock" class="mb-5 scroll-mt-24 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 dark:border-slate-700">
            <div>
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">进 / 出 / 存（库存）</h3>
                <p class="mt-0.5 text-xs text-slate-400">当前剩余为实时库存，不受日期范围影响；历史品名仅按归一 key 汇总展示，不改写原记录。</p>
                <span class="mt-1 inline-block text-xs font-semibold tabular-nums text-brand-600 md:hidden dark:text-brand-400">当前剩余 {{ count($stockRows) }} 项</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400 {{ $stockSectionOpen ? '' : 'hidden md:flex' }}">
                <span>日期</span>
                <input type="date" wire:model.live="stockFrom" class="field-input w-auto py-1.5">
                <span>至</span>
                <input type="date" wire:model.live="stockTo" class="field-input w-auto py-1.5">
            </div>
            <button type="button" wire:click="$toggle('stockSectionOpen')" aria-expanded="{{ $stockSectionOpen ? 'true' : 'false' }}" aria-label="展开或收起进出存表" class="inline-flex min-h-11 items-center md:hidden">
                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"
                     class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150 {{ $stockSectionOpen ? 'rotate-180' : '' }}"><path d="m5 7.5 5 5 5-5"/></svg>
            </button>
        </div>
        @if($stockSectionOpen)
        @if(collect($stockRows)->contains(fn ($r) => ! empty($r['inventory_id'])))
            <p class="border-b border-slate-100 px-5 py-2 text-xs text-slate-400 dark:border-slate-700">拖动 ≡ 可调整顺序（与手机首页库存速览同步）。</p>
        @endif
        <div class="overflow-x-auto">
            <table class="block w-full min-w-0 text-left text-sm md:table md:min-w-[720px]">
                <thead class="sticky top-0 z-10 hidden bg-slate-50 text-xs uppercase tracking-wide text-slate-500 md:table-header-group dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-5 py-3">品名</th>
                        <th class="px-5 py-3 text-right">本期进货量</th>
                        <th class="px-5 py-3 text-right">本期领走量</th>
                        <th class="px-5 py-3 text-right">当前剩余</th>
                        <th class="px-5 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody data-stock-list class="block divide-y divide-slate-100 md:table-row-group dark:divide-slate-700">
                    @forelse($stockRows as $row)
                        <tr @if(! empty($row['inventory_id'])) data-stock-row data-stock-id="{{ $row['inventory_id'] }}" @endif class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-0.5 px-3 py-2 md:table-row md:p-0">
                            <td class="order-1 min-w-0 px-0 py-0 text-slate-700 md:order-none md:table-cell md:px-5 md:py-3 dark:text-slate-200">
                                <div class="flex min-w-0 items-center gap-1">
                                    @if(! empty($row['inventory_id']))
                                        {{-- v5.11.0：拖动手柄（与手机首页「库存速览」同款；仅库存行可拖，历史无库存行不给手柄） --}}
                                        <button type="button" data-stock-drag-handle aria-label="拖动调整 {{ $row['name'] }} 排序" title="按住拖动排序"
                                                class="stock-drag-handle inline-flex h-11 w-7 shrink-0 cursor-grab items-center justify-center text-slate-400 active:cursor-grabbing md:h-8 dark:text-slate-500">
                                            <svg aria-hidden="true" viewBox="0 0 10 16" fill="currentColor" class="h-4 w-2.5"><circle cx="2.5" cy="3" r="1.2"/><circle cx="7.5" cy="3" r="1.2"/><circle cx="2.5" cy="8" r="1.2"/><circle cx="7.5" cy="8" r="1.2"/><circle cx="2.5" cy="13" r="1.2"/><circle cx="7.5" cy="13" r="1.2"/></svg>
                                        </button>
                                    @endif
                                    <button type="button" wire:click="toggleStockDetail('{{ $row['key'] }}')" aria-expanded="{{ $expandedName === $row['key'] ? 'true' : 'false' }}" title="点开看这笔品名的进货与领料明细" class="inline-flex min-h-11 max-w-full items-center font-medium hover:text-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-400 md:min-h-0 dark:text-slate-200 dark:hover:text-brand-400">
                                        <span class="inline-block max-w-[160px] truncate align-bottom" title="{{ $row['name'] }}">{{ $row['name'] }}</span> <span class="text-xs text-slate-400">{{ $row['unit'] }}</span>
                                        <span class="ml-1 text-xs text-brand-500">{{ $expandedName === $row['key'] ? '▾' : '▸' }}</span>
                                    </button>
                                </div>
                            </td>
                            <td class="order-3 min-w-0 px-0 py-0 text-xs text-slate-500 md:order-none md:table-cell md:px-5 md:py-3 md:text-right">
                                <span class="md:hidden">进 {{ number_format($row['in_qty'], 2) }} · 领 {{ number_format($row['out_qty'], 2) }}</span>
                                <span class="hidden md:inline md:text-emerald-600 dark:text-emerald-400">{{ number_format($row['in_qty'], 2) }}</span>
                            </td>
                            <td class="hidden px-0 py-0 text-right text-xs text-amber-600 md:table-cell md:px-5 md:py-3 dark:text-amber-400">{{ number_format($row['out_qty'], 2) }}</td>
                            <td class="order-2 shrink-0 justify-self-end px-0 py-0 text-right text-sm font-semibold tabular-nums text-slate-900 md:order-none md:table-cell md:px-5 md:py-3 md:text-lg md:font-bold dark:text-white"><span class="text-xs font-normal text-slate-400 md:hidden">剩 </span>{{ number_format($row['remaining'], 2) }}</td>
                            <td class="order-4 shrink-0 justify-self-end px-0 py-0 text-right md:order-none md:table-cell md:px-5 md:py-3">
                                @if($row['inventory_id'])
                                    <button type="button" wire:click="openQuickConsumption({{ $row['inventory_id'] }})" class="act-pill act-pill-brand">领料</button>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                        @if($expandedName === $row['key'])
                            <tr class="block bg-slate-50/70 md:table-row dark:bg-slate-700/20">
                                <td colspan="5" class="block px-1 py-2 md:table-cell md:px-5 md:py-3">
                                    <div class="grid gap-3 md:grid-cols-2">
                                        <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-600">
                                            <div class="mb-2 text-xs font-semibold text-emerald-700 dark:text-emerald-400">进货明细（{{ count($stockDetailRows['purchase']) }} 笔 · 删除后库存自动减回）</div>
                                            @forelse($stockDetailRows['purchase'] as $d)
                                                <div class="flex items-center justify-between gap-2 border-t border-slate-100 py-1.5 text-xs dark:border-slate-700">
                                                    <div class="min-w-0 text-slate-600 dark:text-slate-300">
                                                        <span>{{ $d['date'] }}</span>
                                                        <span class="ml-2 font-medium">{{ $d['qty'] }} {{ $d['unit'] }}</span>
                                                        <span class="ml-2 text-slate-400">{{ $d['remark'] }}</span>
                                                        <span class="ml-2 rounded bg-emerald-50 px-1 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">{{ $d['source'] }}</span>
                                                    </div>
                                                    <button type="button" wire:click="deletePurchaseFromStock({{ $d['id'] }})" wire:confirm="确定删除这笔进货：{{ $d['date'] }} {{ $d['qty'] }}{{ $d['unit'] }}？删除后库存会自动减回。" class="act-pill act-pill-danger shrink-0">删除</button>
                                                </div>
                                            @empty
                                                <p class="pt-1 text-xs text-slate-400">该品名在本区间暂无进货明细</p>
                                            @endforelse
                                        </div>
                                        <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-600">
                                            <div class="mb-2 text-xs font-semibold text-amber-700 dark:text-amber-400">领料明细（{{ count($stockDetailRows['consumption']) }} 笔 · 删除后库存自动加回）</div>
                                            @forelse($stockDetailRows['consumption'] as $d)
                                                <div class="flex items-center justify-between gap-2 border-t border-slate-100 py-1.5 text-xs dark:border-slate-700">
                                                    <div class="min-w-0 text-slate-600 dark:text-slate-300">
                                                        <span>{{ $d['date'] }}</span>
                                                        <span class="ml-2 font-medium">{{ $d['qty'] }} {{ $d['unit'] }}</span>
                                                        <span class="ml-2 text-slate-400">{{ $d['remark'] }}</span>
                                                        <span class="ml-2 rounded bg-amber-50 px-1 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">{{ $d['source'] }}</span>
                                                    </div>
                                                    <button type="button" wire:click="deleteConsumptionFromStock({{ $d['id'] }})" wire:confirm="确定删除这笔领料：{{ $d['date'] }} {{ $d['qty'] }}{{ $d['unit'] }}？删除后库存会自动加回。" class="act-pill act-pill-danger shrink-0">删除</button>
                                                </div>
                                            @empty
                                                <p class="pt-1 text-xs text-slate-400">该品名在本区间暂无领料明细</p>
                                            @endforelse
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr class="block md:table-row"><td colspan="5" class="block px-5 py-6 text-center text-sm text-slate-400 md:table-cell">暂无库存与进出记录</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
    </section>

    {{-- R4：每行「领料」弹层，只填数量与可选备注；提交走原封不动的 addConsumption() --}}
    @if($showQuickConsumeModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 px-4 pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]" wire:click="closeQuickConsumeModal">
            <form wire:submit.prevent="submitQuickConsumption" wire:click.stop class="w-full max-w-sm space-y-3 rounded-2xl bg-white p-5 shadow-xl dark:bg-slate-800">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">快速领料</h3>
                        <p class="mt-0.5 text-xs text-slate-400">日期默认今天：{{ $con_date }} · 超库存会被原逻辑拦截</p>
                    </div>
                    <button type="button" wire:click="closeQuickConsumeModal" class="text-sm text-slate-400 hover:text-slate-700 dark:hover:text-slate-200">关闭</button>
                </div>
                <div>
                    <label class="field-label">数量</label>
                    <input class="field-input" wire:model="quickConsumeQty" inputmode="decimal" placeholder="0">
                    @error('con_qty') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">备注（可选）</label>
                    <input class="field-input" wire:model="quickConsumeRemark">
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">确认领料</button>
                    <button type="button" wire:click="closeQuickConsumeModal" class="rounded-xl border border-slate-200 px-4 py-2 text-sm text-slate-600 dark:border-slate-600 dark:text-slate-300">取消</button>
                </div>
            </form>
        </div>
    @endif

    {{-- v5.11.0：支出明细「编辑」弹层（全字段编辑；保存时自动修正库存） --}}
    @if($showEditExpenseModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 px-4 pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]" wire:click="closeEditExpenseModal">
            <form wire:submit.prevent="saveEditExpense" wire:click.stop class="max-h-[90vh] w-full max-w-md space-y-3 overflow-y-auto rounded-2xl bg-white p-5 shadow-xl dark:bg-slate-800">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">编辑支出记录</h3>
                        <p class="mt-0.5 text-xs text-slate-400">保存后会自动修正库存（换品名 / 改数量都会先扣回旧库存再加新库存）</p>
                    </div>
                    <button type="button" wire:click="closeEditExpenseModal" class="text-sm text-slate-400 hover:text-slate-700 dark:hover:text-slate-200">关闭</button>
                </div>
                <div>
                    <label class="field-label">日期</label>
                    <input type="date" class="field-input" wire:model="edit_exp_date">
                    @error('edit_exp_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">类别</label>
                    <select class="field-input max-w-full truncate" wire:model.live="edit_exp_category">
                        @foreach(\App\Models\PurchaseRecord::$creatableCategories as $value => $label)
                            <option value="{{ $value }}" @selected($edit_exp_category === $value)>{{ $label }}</option>
                        @endforeach
                        @if($edit_exp_category !== '' && ! array_key_exists($edit_exp_category, \App\Models\PurchaseRecord::$creatableCategories))
                            {{-- 历史兼容类别（水电 / 日常用品）只在本记录原本就是该类别时才保留可选，不对其它记录开放 --}}
                            <option value="{{ $edit_exp_category }}" selected>{{ \App\Models\PurchaseRecord::$categoryLabels[$edit_exp_category] ?? $edit_exp_category }}</option>
                        @endif
                    </select>
                    @error('edit_exp_category') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                {{-- v5.12.0：入库勾选（所有类别可勾/取消；是否入库唯一依据 affects_inventory） --}}
                <div>
                    <label class="flex items-center gap-2 text-base text-slate-600 dark:text-slate-300">
                        <input type="checkbox" wire:model.live="edit_exp_inventory" class="h-4 w-4 rounded border-slate-300">
                        入库（勾选后自动增加库存；取消后从库存扣除）
                    </label>
                    @error('edit_exp_inventory') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">项目 / 品名</label>
                    <input class="field-input" wire:model="edit_exp_product" placeholder="如：房租 / 硫酸">
                    @error('edit_exp_product') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                @if($edit_exp_category === \App\Models\PurchaseRecord::CATEGORY_RAW_MATERIAL)
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="field-label">数量</label>
                            <input class="field-input" wire:model.live="edit_exp_qty" inputmode="decimal" placeholder="0">
                            @error('edit_exp_qty') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="field-label">单价</label>
                            <input class="field-input" wire:model.live="edit_exp_price" inputmode="decimal" placeholder="0.00">
                            @error('edit_exp_price') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="field-label">单位</label>
                            <input class="field-input" wire:model="edit_exp_unit" placeholder="公斤 / 升 / 桶 / 瓶">
                            @error('edit_exp_unit') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="field-label">金额（元）</label>
                            <input class="field-input text-lg font-semibold" wire:model.live="edit_exp_amount" inputmode="decimal" placeholder="0.00">
                            @error('edit_exp_amount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="field-label">数量 <span class="text-xs font-normal text-slate-400">留空按 1</span></label>
                            <input class="field-input" wire:model="edit_exp_qty" inputmode="decimal" placeholder="1">
                            @error('edit_exp_qty') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="field-label">单位</label>
                            <input class="field-input" wire:model="edit_exp_unit" placeholder="月 / 个（可手填）">
                            @error('edit_exp_unit') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label class="field-label">金额（元）</label>
                        <input class="field-input text-lg font-semibold" wire:model="edit_exp_amount" inputmode="decimal" placeholder="0.00">
                        @error('edit_exp_amount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div>
                    <label class="field-label">备注</label>
                    <input class="field-input" wire:model="edit_exp_remark">
                    @error('edit_exp_remark') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">保存修改</button>
                    <button type="button" wire:click="closeEditExpenseModal" class="rounded-xl border border-slate-200 px-4 py-2 text-sm text-slate-600 dark:border-slate-600 dark:text-slate-300">取消</button>
                </div>
            </form>
        </div>
    @endif

    {{-- 经营概览与筛选（v1.6.0 起记账页只留支出合计；毛利请到财务报表查看，汇总口径未改） --}}
    <div class="mb-4 grid grid-cols-1 gap-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs font-medium text-rose-600 dark:text-rose-400">支出合计</div>
                <div class="flex items-center gap-1 rounded-lg bg-slate-100 p-0.5 text-xs dark:bg-slate-700/50" role="group" aria-label="支出合计区间">
                    @foreach(['month' => '月度', 'quarter' => '季度', 'year' => '年度'] as $periodKey => $periodLabel)
                        <button type="button" wire:click="setExpensePeriod('{{ $periodKey }}')" wire:loading.attr="disabled"
                                class="min-h-11 min-w-11 rounded-md px-2 py-1 font-medium transition {{ $expensePeriod === $periodKey ? 'bg-white text-brand-600 shadow-sm dark:bg-slate-600 dark:text-brand-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}">{{ $periodLabel }}</button>
                    @endforeach
                </div>
            </div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">¥{{ number_format($expenseBreakdown['total'], 2) }}</div>
            <div class="mt-3 space-y-1.5">
                @forelse($expenseBreakdown['rows'] as $c)
                    <div class="flex items-center gap-2 text-xs">
                        <span class="w-20 shrink-0 truncate text-slate-600 dark:text-slate-300" title="{{ $c['label'] }}">{{ $c['label'] }}</span>
                        <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                            <span class="block h-full rounded-full bg-brand-500" style="width: {{ $c['percent'] }}%"></span>
                        </span>
                        <span class="w-10 shrink-0 text-right text-slate-400">{{ $c['percent'] }}%</span>
                        <span class="w-20 shrink-0 text-right font-medium text-slate-700 dark:text-slate-200">¥{{ number_format($c['amount'], 2) }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">本期暂无支出</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- R3：销售收入与应收两块已移入财务报表页，记账页只专注记账 --}}

    {{-- R1：常用项目管理抽屉（不新增页面 / 菜单 / 路由；只写 quick_expense_items 新表） --}}
    @if($showQuickItemManager)
        <div class="fixed inset-0 z-50 flex justify-end bg-slate-900/40" wire:click="closeQuickItemManager">
            <aside class="h-full max-h-[85vh] w-full max-w-md overflow-y-auto bg-white p-5 pt-[calc(1.25rem+env(safe-area-inset-top))] pb-[calc(1.25rem+env(safe-area-inset-bottom))] shadow-xl dark:bg-slate-800" wire:click.stop>
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white">管理常用项目</h3>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">所有账号共用；停用或删除不影响历史支出记录。</p>
                    </div>
                    <button type="button" wire:click="closeQuickItemManager" class="text-sm text-slate-400 hover:text-slate-700 dark:hover:text-slate-200">关闭</button>
                </div>

                <form wire:submit.prevent="saveQuickItem" class="mb-5 space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-600">
                    <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $qiEditingId ? '编辑项目' : '新增项目' }}</div>
                    <div>
                        <label class="field-label">显示名</label>
                        <input class="field-input" wire:model="qiName" placeholder="如：车费">
                        @error('qiName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label">类别</label>
                        <select class="field-input max-w-full truncate" wire:model="qiCategory">
                            @foreach(\App\Models\PurchaseRecord::$creatableCategories as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('qiCategory') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap items-center gap-4 text-sm text-slate-600 dark:text-slate-300">
                        <label class="flex items-center gap-1.5">
                            <input type="checkbox" wire:model="qiInventory" class="rounded border-slate-300">
                            入库（用本项目记支出时自动加库存）
                        </label>
                        <label class="flex items-center gap-1.5">
                            <input type="checkbox" wire:model="qiIsActive" class="rounded border-slate-300">
                            启用
                        </label>
                    </div>
                    <p class="text-xs text-slate-400 dark:text-slate-500">原材料化学品固定入库，其他类别勾选后生效。</p>
                    <div>
                        <label class="field-label">排序号（小的在前）</label>
                        <input type="number" min="0" class="field-input" wire:model.number="qiSortOrder">
                        @error('qiSortOrder') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">保存</button>
                        <button type="button" wire:click="resetQuickItemForm" class="rounded-xl border border-slate-200 px-4 py-2 text-sm text-slate-600 dark:border-slate-600 dark:text-slate-300">重置</button>
                    </div>
                </form>

                <div class="space-y-2">
                    <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">当前清单（{{ count($managedQuickItems) }} 项）</div>
                    @forelse($managedQuickItems as $row)
                        <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-600">
                            <div class="min-w-0">
                                <div class="truncate font-medium text-slate-800 dark:text-slate-100">{{ $row['name'] }} <span class="text-xs text-slate-400">#{{ $row['sort_order'] }}</span></div>
                                <div class="text-xs text-slate-400">{{ $row['category_label'] }}{{ $row['inventory'] ? ' · 入库' : '' }}{{ $row['is_active'] ? '' : ' · 已停用' }}</div>
                            </div>
                            <div class="flex shrink-0 gap-2">
                                <button type="button" wire:click="editQuickItem({{ $row['id'] }})" class="act-pill act-pill-neutral">编辑</button>
                                <button type="button" wire:click="deleteQuickItem({{ $row['id'] }})" wire:confirm="删除该项目？历史支出记录不会受影响。" class="act-pill act-pill-danger">删除</button>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400">暂无项目，可在上方新增；也可直接在记账表单手填项目名。</p>
                    @endforelse
                </div>
            </aside>
        </div>
    @endif
</div>
