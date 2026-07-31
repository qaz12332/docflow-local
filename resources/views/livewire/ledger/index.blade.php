<div>
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-slate-900 dark:text-white">记账管理</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">销售收入 · 原料采购 · 库存与利润核算</p>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- 汇总 --}}
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">销售收入</div>
            <div class="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">¥{{ number_format($income, 2) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">原料成本</div>
            <div class="mt-1 text-2xl font-bold text-rose-600 dark:text-rose-400">¥{{ number_format($cost, 2) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">毛利</div>
            <div class="mt-1 text-2xl font-bold {{ $profit >= 0 ? 'text-brand-600 dark:text-brand-400' : 'text-rose-600' }}">¥{{ number_format($profit, 2) }}</div>
        </div>
    </div>

    {{-- 日期范围筛选 --}}
    <div class="mb-5 flex flex-wrap items-center gap-3 text-sm text-slate-500 dark:text-slate-400">
        <span>日期</span>
        <input type="date" wire:model.live="filterFrom" class="field-input w-auto py-1.5">
        <span>至</span>
        <input type="date" wire:model.live="filterTo" class="field-input w-auto py-1.5">
        @if($filterFrom || $filterTo)
            <button wire:click="$set('filterFrom',''); $set('filterTo','')" class="text-xs text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">清除筛选</button>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- 销售收入 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 flex items-center justify-between text-sm font-semibold text-slate-700 dark:text-slate-200">
                <span>登记销售收入</span>
                <button wire:click="exportSalesCsv" wire:loading.attr="disabled" class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">
                    <span wire:loading.remove>⬇ 导出</span><span wire:loading>导出中…</span>
                </button>
            </h3>
            <form wire:submit.prevent="addSale" class="mb-4 space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="field-label">日期</label><input type="date" class="field-input" wire:model="sale_date" value="{{ $sale_date }}"></div>
                    <div><label class="field-label">金额</label><input class="field-input" wire:model="sale_amount" inputmode="decimal" placeholder="0.00"></div>
                    <div><label class="field-label">客户</label>
                        <select class="field-input" wire:model="sale_customer_id"><option value="">（可选）</option>@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                    </div>
                    <div><label class="field-label">关联订单</label>
                        <select class="field-input" wire:model="sale_order_id"><option value="">（可选）</option>@foreach($orders as $o)<option value="{{ $o->id }}">{{ $o->order_no }}</option>@endforeach</select>
                    </div>
                </div>
                <div><label class="field-label">备注</label><input class="field-input" wire:model="sale_remark"></div>
                <button type="submit" class="magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">登记收入</button>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-700/40"><tr><th class="px-2 py-2">日期</th><th class="px-2 py-2">客户</th><th class="px-2 py-2">金额</th><th class="px-2 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($sales as $s)
                            <tr><td class="px-2 py-2 text-slate-500">{{ $s->record_date }}</td><td class="px-2 py-2 text-slate-700 dark:text-slate-200">{{ $s->customer->name ?? '—' }}</td><td class="px-2 py-2 font-medium text-slate-800 dark:text-slate-100">¥{{ number_format($s->amount,2) }}</td><td class="px-2 py-2 text-right"><button wire:click.confirm="删除该记录？" wire:click="deleteSale({{ $s->id }})" class="text-rose-500 hover:text-rose-600">删除</button></td></tr>
                        @empty
                            <tr><td colspan="4" class="px-2 py-6 text-center text-sm text-slate-400">暂无收入记录</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 原料采购 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 flex items-center justify-between text-sm font-semibold text-slate-700 dark:text-slate-200">
                <span>登记原料采购</span>
                <button wire:click="exportPurchasesCsv" wire:loading.attr="disabled" class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">
                    <span wire:loading.remove>⬇ 导出</span><span wire:loading>导出中…</span>
                </button>
            </h3>
            <form wire:submit.prevent="addPurchase" class="mb-4 space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="field-label">日期</label><input type="date" class="field-input" wire:model="pur_date" value="{{ $pur_date }}"></div>
                    <div><label class="field-label">数量</label><input class="field-input" wire:model="pur_qty" inputmode="decimal" placeholder="0"></div>
                    <div><label class="field-label">供应商</label><input class="field-input" wire:model="pur_supplier"></div>
                    <div><label class="field-label">单位</label><input class="field-input" wire:model="pur_unit"></div>
                    <div class="col-span-2"><label class="field-label">产品/原料名称</label><input class="field-input" wire:model="pur_product"></div>
                    <div class="col-span-2"><label class="field-label">单价</label><input class="field-input" wire:model="pur_price" inputmode="decimal" placeholder="0.00"></div>
                </div>
                <div><label class="field-label">备注</label><input class="field-input" wire:model="pur_remark"></div>
                <button type="submit" class="magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">登记采购</button>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-700/40"><tr><th class="px-2 py-2">日期</th><th class="px-2 py-2">产品</th><th class="px-2 py-2">数量</th><th class="px-2 py-2">总额</th><th class="px-2 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($purchases as $p)
                            <tr><td class="px-2 py-2 text-slate-500">{{ $p->record_date }}</td><td class="px-2 py-2 text-slate-700 dark:text-slate-200">{{ $p->product_name }}</td><td class="px-2 py-2 text-slate-600">{{ $p->qty }} {{ $p->unit }}</td><td class="px-2 py-2 font-medium text-slate-800 dark:text-slate-100">¥{{ number_format($p->total,2) }}</td><td class="px-2 py-2 text-right"><button wire:click.confirm="删除该记录？" wire:click="deletePurchase({{ $p->id }})" class="text-rose-500 hover:text-rose-600">删除</button></td></tr>
                        @empty
                            <tr><td colspan="5" class="px-2 py-6 text-center text-sm text-slate-400">暂无采购记录</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- 库存 --}}
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">库存（由采购入库自动更新）</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-700/40"><tr><th class="px-3 py-2">产品/原料</th><th class="px-3 py-2">数量</th><th class="px-3 py-2">单位</th><th class="px-3 py-2">最近更新</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse($inventories as $inv)
                        <tr><td class="px-3 py-2 text-slate-800 dark:text-slate-100">{{ $inv->product_name }}</td><td class="px-3 py-2 font-medium text-slate-800 dark:text-slate-100">{{ number_format($inv->qty,2) }}</td><td class="px-3 py-2 text-slate-600">{{ $inv->unit ?? '—' }}</td><td class="px-3 py-2 text-slate-500">{{ $inv->last_updated ? $inv->last_updated->format('Y-m-d H:i') : '—' }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-6 text-center text-sm text-slate-400">暂无库存</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
