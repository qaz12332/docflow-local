<div class="mx-auto max-w-6xl space-y-6">

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">财务报表</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">按区间汇总收入、支出与利润。生产消耗只扣库存、不计入利润（避免与原料采购重复算成本）。</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('reports.financial.print', ['from' => $from, 'to' => $to]) }}" target="_blank"
               class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                <flux:icon name="printer" class="h-4 w-4" />
                打印 / 保存 PDF
            </a>
            <button wire:click="exportCsv"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                <flux:icon name="arrow-down-tray" class="h-4 w-4" />
                导出 CSV
            </button>
        </div>
    </div>

    {{-- 筛选区 --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-end gap-4">
            <div>
                <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">统计方式</label>
                <select wire:model.live="rangeMode"
                        class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 min-h-11 text-base text-slate-900 shadow-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="month">按月</option>
                    <option value="custom">自定义区间</option>
                </select>
            </div>

            @if ($rangeMode === 'month')
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">年份月份</label>
                    <input type="month" wire:model.live="yearMonth" wire:change="applyMonth"
                           class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 min-h-11 text-base text-slate-900 shadow-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            @else
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">开始日期</label>
                    <input type="date" wire:model.live="from" wire:change="applyCustom"
                           class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 min-h-11 text-base text-slate-900 shadow-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">结束日期</label>
                    <input type="date" wire:model.live="to" wire:change="applyCustom"
                           class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 min-h-11 text-base text-slate-900 shadow-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            @endif

            <div class="ml-auto text-sm text-slate-500 dark:text-slate-400">
                当前区间：<span class="font-semibold text-slate-700 dark:text-slate-200">{{ $from }}</span> 至 <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $to }}</span>
            </div>
        </div>
    </div>

    {{-- 汇总卡片 --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-sm text-slate-500 dark:text-slate-400">收入合计</div>
            <div class="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">¥{{ number_format($income, 2) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-sm text-slate-500 dark:text-slate-400">支出合计</div>
            <div class="mt-1 text-2xl font-bold text-rose-600 dark:text-rose-400">¥{{ number_format($expense, 2) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-sm text-slate-500 dark:text-slate-400">利润（收入 − 支出）</div>
            <div class="mt-1 text-2xl font-bold {{ $profit >= 0 ? 'text-brand-600 dark:text-brand-400' : 'text-rose-600' }}">¥{{ number_format($profit, 2) }}</div>
        </div>
    </div>

    {{-- 支出按分类 --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">支出构成（按类别）</h3>
        @if (count($expenseByCat) === 0)
            <p class="py-4 text-center text-sm text-slate-400">该区间暂无支出记录</p>
        @else
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($expenseByCat as $cat => $amt)
                    <div class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-4 py-3 dark:border-slate-800 dark:bg-slate-950">
                        <span class="text-sm text-slate-600 dark:text-slate-300">{{ \App\Models\PurchaseRecord::$categoryLabels[$cat] ?? $cat }}</span>
                        <span class="text-sm font-bold text-slate-800 dark:text-slate-100">¥{{ number_format($amt, 2) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- 销售收入明细 --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">销售收入明细</h3>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-xs uppercase tracking-wider text-slate-400 dark:border-slate-700">
                        <th class="px-3 py-2">日期</th>
                        <th class="px-3 py-2">客户</th>
                        <th class="px-3 py-2">关联订单</th>
                        <th class="px-3 py-2 text-right">金额</th>
                        <th class="px-3 py-2">备注</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sales as $s)
                        <tr class="border-b border-slate-100 dark:border-slate-800">
                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $s->record_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="max-w-[200px] px-3 py-2 text-slate-700 dark:text-slate-200"><span class="block truncate" title="{{ $s->customer?->name ?? '—' }}">{{ $s->customer?->name ?? '—' }}</span></td>
                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $s->order?->order_no ?? '—' }}</td>
                            <td class="px-3 py-2 text-right font-medium text-emerald-600 dark:text-emerald-400">¥{{ number_format((float) $s->amount, 2) }}</td>
                            <td class="max-w-[200px] px-3 py-2 text-slate-500 dark:text-slate-400"><span class="block truncate" title="{{ $s->remark ?? '' }}">{{ $s->remark ?? '' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-sm text-slate-400">该区间暂无销售收入</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- R3：应收账款明细（从记账页迁入；全量未结款，不受上方区间筛选影响） --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-300">应收账款明细（未结款销售订单）</h3>
                <p class="mt-0.5 text-xs text-slate-400">应收账款（未结款）：全部未结款销售订单，不受统计区间影响。</p>
            </div>
            <span class="text-sm font-semibold text-amber-600 dark:text-amber-400">合计 ¥{{ number_format($receivableTotal, 2) }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-xs uppercase tracking-wider text-slate-400 dark:border-slate-700">
                        <th class="px-3 py-2">客户</th>
                        <th class="px-3 py-2">订单号</th>
                        <th class="px-3 py-2">状态</th>
                        <th class="px-3 py-2 text-right">金额</th>
                        <th class="px-3 py-2">逾期天数</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($receivableOrders as $r)
                        <tr class="border-b border-slate-100 dark:border-slate-800">
                            <td class="max-w-[200px] px-3 py-2 text-slate-700 dark:text-slate-200"><span class="block truncate" title="{{ $r['customer_name'] }}">{{ $r['customer_name'] }}</span></td>
                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $r['order_no'] }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $r['status_label'] }}</td>
                            <td class="px-3 py-2 text-right font-medium text-slate-800 dark:text-slate-100">¥{{ number_format($r['amount'], 2) }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $r['days'] }} 天</td>
                            <td class="px-3 py-2 text-right"><a href="{{ url('/orders/'.$r['id'].'/edit') }}" class="text-brand-600 hover:text-brand-700 dark:text-brand-400">查看 ›</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-slate-400">暂无未结款应收 👍</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- 支出明细 --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">支出明细</h3>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-xs uppercase tracking-wider text-slate-400 dark:border-slate-700">
                        <th class="px-3 py-2">日期</th>
                        <th class="px-3 py-2">类别</th>
                        <th class="px-3 py-2">对象/供应商</th>
                        <th class="px-3 py-2">项目</th>
                        <th class="px-3 py-2 text-right">金额</th>
                        <th class="px-3 py-2">备注</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($expenses as $e)
                        <tr class="border-b border-slate-100 dark:border-slate-800">
                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $e->record_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-3 py-2 text-slate-700 dark:text-slate-200">{{ $e->categoryLabel() }}</td>
                            <td class="max-w-[200px] px-3 py-2 text-slate-700 dark:text-slate-200"><span class="block truncate" title="{{ $e->supplier ?? '—' }}">{{ $e->supplier ?? '—' }}</span></td>
                            <td class="max-w-[200px] px-3 py-2 text-slate-700 dark:text-slate-200"><span class="block truncate" title="{{ $e->product_name }}">{{ $e->product_name }}</span></td>
                            <td class="px-3 py-2 text-right font-medium text-rose-600 dark:text-rose-400">¥{{ number_format((float) $e->total, 2) }}</td>
                            <td class="max-w-[200px] px-3 py-2 text-slate-500 dark:text-slate-400"><span class="block truncate" title="{{ $e->remark ?? '' }}">{{ $e->remark ?? '' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-slate-400">该区间暂无支出记录</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- 生产消耗明细（仅展示，不计利润） --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-3 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-300">生产消耗明细</h3>
            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs text-amber-600 dark:bg-amber-900/30 dark:text-amber-300">仅扣库存，不计入利润</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-xs uppercase tracking-wider text-slate-400 dark:border-slate-700">
                        <th class="px-3 py-2">日期</th>
                        <th class="px-3 py-2">原料</th>
                        <th class="px-3 py-2 text-right">消耗数量</th>
                        <th class="px-3 py-2">单位</th>
                        <th class="px-3 py-2">备注</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($consumptions as $c)
                        <tr class="border-b border-slate-100 dark:border-slate-800">
                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $c->record_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="max-w-[200px] px-3 py-2 text-slate-700 dark:text-slate-200"><span class="block truncate" title="{{ $c->product_name }}">{{ $c->product_name }}</span></td>
                            <td class="px-3 py-2 text-right font-medium text-slate-700 dark:text-slate-200">{{ $c->qty }}</td>
                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $c->unit ?? '—' }}</td>
                            <td class="max-w-[200px] px-3 py-2 text-slate-500 dark:text-slate-400"><span class="block truncate" title="{{ $c->remark ?? '' }}">{{ $c->remark ?? '' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-sm text-slate-400">该区间暂无生产消耗记录</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
