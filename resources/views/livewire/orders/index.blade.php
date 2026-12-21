<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">订单跟进</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">草稿 → 已发货 → 已对账 → 已结款 全流程追踪</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <button wire:click="exportCsv" wire:loading.attr="disabled"
                    class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                <span wire:loading.remove>⬇ 导出 CSV</span>
                <span wire:loading>导出中…</span>
            </button>
            <a href="{{ route('orders.create') }}"
               class="magnetic rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                + 新增订单
            </a>
        </div>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- 状态统计 --}}
    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @php
            $statMeta = [
                'draft' => ['label'=>'草稿', 'cls'=>'bg-slate-100 text-slate-600 dark:bg-slate-700/50 dark:text-slate-300'],
                'shipped' => ['label'=>'已发货', 'cls'=>'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300'],
                'reconciled' => ['label'=>'已对账', 'cls'=>'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300'],
                'settled' => ['label'=>'已结款', 'cls'=>'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'],
            ];
        @endphp
        @foreach ($statuses as $st)
            @php $isStageActive = ($filterStatus === $st); @endphp
            {{-- v5.10.0：状态卡片改为可点击的阶段标签（点已选中的再点回到全部） --}}
            <button type="button"
                    wire:click="$set('filterStatus', '{{ $isStageActive ? '' : $st }}')"
                    title="筛选「{{ $statMeta[$st]['label'] }}」订单"
                    class="rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:border-brand-400 dark:bg-slate-800 {{ $isStageActive ? 'border-brand-400 ring-2 ring-brand-500' : 'border-slate-200 dark:border-slate-700' }}">
                <div class="text-2xl font-bold text-slate-900 dark:text-white">{{ $stats[$st] }}</div>
                <div class="mt-1 text-xs font-medium {{ $statMeta[$st]['cls'] }} inline-block rounded-full px-2 py-0.5">{{ $statMeta[$st]['label'] }}</div>
            </button>
        @endforeach
    </div>

    {{-- 筛选 --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <input type="text" wire:model.live="search" placeholder="搜索订单号 / 客户单号 / 客户"
               class="field-input w-64" wire:loading.class="opacity-60">
        <select wire:model.live="filterType" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部类型</option>
            <option value="sale">销售订单</option>
            <option value="purchase">采购订单</option>
        </select>
        <select wire:model.live="filterStatus" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部状态</option>
            @foreach ($statuses as $st)
                <option value="{{ $st }}">{{ \App\Models\Order::statusLabel($st) }}</option>
            @endforeach
        </select>
        <div class="flex flex-wrap items-center gap-2 text-sm text-slate-500 dark:text-slate-400">
            <span>日期</span>
            <input type="date" wire:model.live="filterFrom" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <span>至</span>
            <input type="date" wire:model.live="filterTo" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">订单号</th>
                        <th class="px-4 py-3">客户单号</th>
                        <th class="px-4 py-3">类型</th>
                        <th class="px-4 py-3">客户</th>
                        <th class="px-4 py-3">日期</th>
                        <th class="px-4 py-3">金额</th>
                        <th class="px-4 py-3">状态</th>
                        <th class="px-4 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($orders as $o)
                        @php
                            $badge = [
                                'draft' => 'bg-slate-100 text-slate-600 dark:bg-slate-700/50 dark:text-slate-300',
                                'shipped' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                                'reconciled' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                                'settled' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                            ][$o->status] ?? 'bg-slate-100 text-slate-600';
                        @endphp
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ $o->order_no }}</td>
                            <td class="max-w-[140px] truncate px-4 py-3" title="{{ $o->customer_order_no }}">{{ $o->customer_order_no ?: '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $o->type === 'purchase' ? '采购' : '销售' }}</td>
                            <td class="min-w-0 max-w-[200px] px-4 py-3 text-slate-600 dark:text-slate-300"><span class="block truncate" title="{{ $o->customer?->name ?? '—' }}">{{ $o->customer?->name ?? '—' }}</span></td>
                            <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ $o->order_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-800 dark:text-slate-100">¥{{ number_format($o->total_amount, 2) }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold {{ $badge }}">{{ \App\Models\Order::statusLabel($o->status) }}</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end items-center gap-2">
                                    @if($o->status !== 'draft')
                                        <button wire:click="revoke({{ $o->id }})" title="回退状态" class="act-pill act-pill-icon act-pill-neutral">←</button>
                                    @endif
                                    @php
                                        $delivery = $o->type === 'sale' ? $o->documents->firstWhere('type', 'delivery') : null;
                                    @endphp
                                    @if($o->type === 'sale')
                                        {{-- v5.10.0：销售单每行按状态给「下一步」按钮（draft→送货 / shipped→去对账 / reconciled→结款 / settled→无） --}}
                                        @if($o->status === 'draft')
                                            @if($delivery)
                                                <a href="{{ route('documents.edit', $delivery->id) }}" class="act-pill act-pill-success">送货单 ↗</a>
                                            @else
                                                <button type="button" wire:click="generateDelivery({{ $o->id }})" wire:confirm="根据订单 {{ $o->order_no }} 生成送货单？" class="act-pill act-pill-brand">🚚 送货</button>
                                            @endif
                                        @elseif($o->status === 'shipped')
                                            <a href="{{ route('documents.create', array_filter(['type' => 'statement', 'customer' => $o->customer_id])) }}" class="act-pill act-pill-brand">去对账</a>
                                        @elseif($o->status === 'reconciled')
                                            <button wire:click="advance({{ $o->id }})" wire:confirm="确认将订单 {{ $o->order_no }} 标记为已结款并自动入账？" class="act-pill act-pill-success">结款</button>
                                        @endif
                                    @else
                                        @if($o->status !== 'settled')
                                            <button wire:click="advance({{ $o->id }})" title="推进状态" class="act-pill act-pill-brand">推进 →</button>
                                        @endif
                                    @endif
                                    <a href="{{ route('orders.edit', $o->id) }}" class="act-pill act-pill-neutral">编辑</a>
                                    <button wire:click="delete({{ $o->id }})" wire:confirm="确定删除该订单？" class="act-pill act-pill-danger">删除</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <x-empty-state icon="queue-list" :cta="['url' => route('orders.create'), 'label' => '+ 新增订单']">
                                    还没有订单。录入销售 / 采购订单后，可跟踪「发货 → 对账 → 结款」全流程。
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">{{ $orders->links() }}</div>
    </div>
</div>
