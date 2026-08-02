<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">记账管理</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">销售收入（订单自动登记） · 支出登记（含房租/水电等） · 生产消耗 · 库存与利润核算</p>
        </div>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- 汇总（紧凑小卡，对齐订单页状态卡风格） --}}
    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs font-medium text-emerald-600 dark:text-emerald-400">销售收入</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">¥{{ number_format($income, 2) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs font-medium text-rose-600 dark:text-rose-400">支出合计</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">¥{{ number_format($expense, 2) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs font-medium text-brand-600 dark:text-brand-400">毛利</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">¥{{ number_format($profit, 2) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs font-medium text-amber-600 dark:text-amber-400">应收账款（未结款）</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">¥{{ number_format($receivableTotal, 2) }}</div>
        </div>
    </div>

    {{-- 日期范围筛选 --}}
    <div class="mb-4 flex flex-wrap items-center gap-3 text-sm text-slate-500 dark:text-slate-400">
        <span>日期</span>
        <input type="date" wire:model.live="filterFrom" class="field-input w-auto py-1.5">
        <span>至</span>
        <input type="date" wire:model.live="filterTo" class="field-input w-auto py-1.5">
        @if($filterFrom || $filterTo)
            <button wire:click="$set('filterFrom',''); $set('filterTo','')" class="text-xs text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">清除筛选</button>
        @endif
    </div>

    {{-- 各功能区：整行全宽卡片，自上而下排列 --}}
    <div class="space-y-4">

        {{-- 销售收入（只读，由已结款订单自动登记） --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-700">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">销售收入</h3>
                <button wire:click="exportSalesCsv" wire:loading.attr="disabled" class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">
                    <span wire:loading.remove>⬇ 导出</span><span wire:loading>导出中…</span>
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400"><tr><th class="px-4 py-3">日期</th><th class="px-4 py-3">客户</th><th class="px-4 py-3">关联订单</th><th class="px-4 py-3">金额</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($sales as $s)
                            <tr><td class="px-4 py-3 text-slate-500">{{ $s->record_date }}</td><td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ $s->customer?->name ?? '—' }}</td><td class="px-4 py-3 text-slate-600">{{ $s->order?->order_no ?? '—' }}</td><td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">¥{{ number_format($s->amount,2) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-400">暂无收入记录（销售订单「标记已结款」后会自动出现）</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 登记支出 --}}
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-700">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">登记支出</h3>
                <button wire:click="exportExpenseCsv" wire:loading.attr="disabled" class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">
                    <span wire:loading.remove>⬇ 导出</span><span wire:loading>导出中…</span>
                </button>
            </div>
            <div class="p-4">
                <form wire:submit.prevent="addExpense" class="mb-4 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="field-label">日期</label><input type="date" class="field-input" wire:model="exp_date"></div>
                        <div><label class="field-label">类别</label>
                            <select class="field-input" wire:model.live="exp_category">
                                @foreach(\App\Models\PurchaseRecord::$categoryLabels as $k => $label)
                                    <option value="{{ $k }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div><label class="field-label">对象 / 供应商</label><input class="field-input" wire:model="exp_party" placeholder="如：房东 / 物业 / 某超市"></div>
                        <div><label class="field-label">项目 / 品名</label><input class="field-input" wire:model="exp_product" placeholder="如：硫酸 / 8月房租 / 打印纸"></div>
                        @if($exp_category === \App\Models\PurchaseRecord::CATEGORY_RAW_MATERIAL)
                            <div><label class="field-label">数量</label><input class="field-input" wire:model="exp_qty" inputmode="decimal" placeholder="0"></div>
                            <div><label class="field-label">单位</label><input class="field-input" wire:model="exp_unit" placeholder="kg / 个"></div>
                            <div class="col-span-2"><label class="field-label">单价</label><input class="field-input" wire:model="exp_price" inputmode="decimal" placeholder="0.00"></div>
                        @else
                            <div class="col-span-2"><label class="field-label">金额</label><input class="field-input" wire:model="exp_amount" inputmode="decimal" placeholder="0.00"></div>
                        @endif
                    </div>
                    <div><label class="field-label">备注</label><input class="field-input" wire:model="exp_remark"></div>
                    <button type="submit" class="magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">登记支出</button>
                    <p class="text-xs text-slate-400">提示：选「原材料采购」会同时入库；选房租/水电/日常用品/其他只记一笔花费，不动库存。</p>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400"><tr><th class="px-4 py-3">日期</th><th class="px-4 py-3">类别</th><th class="px-4 py-3">项目</th><th class="px-4 py-3">数量</th><th class="px-4 py-3">金额</th><th class="px-4 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($expenses as $e)
                            <tr>
                                <td class="px-4 py-3 text-slate-500">{{ $e->record_date }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $e->categoryLabel() }}</td>
                                <td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ $e->product_name }}@if($e->supplier) <span class="text-slate-400">· {{ $e->supplier }}</span>@endif</td>
                                <td class="px-4 py-3 text-slate-600">@if($e->category === \App\Models\PurchaseRecord::CATEGORY_RAW_MATERIAL){{ $e->qty }} {{ $e->unit }}@else — @endif</td>
                                <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">¥{{ number_format($e->total,2) }}</td>
                                <td class="px-4 py-3 text-right"><button wire:click="deleteExpense({{ $e->id }})" wire:confirm="删除该记录？" class="text-rose-500 hover:text-rose-600">删除</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-6 text-center text-sm text-slate-400">暂无支出记录</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 生产消耗（领料） --}}
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-700">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">登记生产消耗（领料）</h3>
                <button wire:click="exportConsumptionCsv" wire:loading.attr="disabled" class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">
                    <span wire:loading.remove>⬇ 导出</span><span wire:loading>导出中…</span>
                </button>
            </div>
            <div class="p-4">
                @if($inventories->isEmpty())
                    <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">暂无库存。请先在「登记支出」里选「原材料采购」入库，才能登记消耗。</p>
                @endif
                <form wire:submit.prevent="addConsumption" class="mb-4 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="field-label">日期</label><input type="date" class="field-input" wire:model="con_date"></div>
                        <div><label class="field-label">消耗数量</label><input class="field-input" wire:model="con_qty" inputmode="decimal" placeholder="0"></div>
                        <div class="col-span-2"><label class="field-label">选择库存原料</label>
                            <select class="field-input" wire:model="con_inventory_id">
                                <option value="">— 请选择 —</option>
                                @foreach($inventories as $inv)
                                    <option value="{{ $inv->id }}">{{ $inv->product_name }}（库存 {{ number_format((float)$inv->qty,2) }} {{ $inv->unit ?? '' }}）</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div><label class="field-label">备注</label><input class="field-input" wire:model="con_remark"></div>
                    <button type="submit" class="magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">登记消耗</button>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400"><tr><th class="px-4 py-3">日期</th><th class="px-4 py-3">原料</th><th class="px-4 py-3">消耗数量</th><th class="px-4 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($consumptions as $c)
                            <tr><td class="px-4 py-3 text-slate-500">{{ $c->record_date }}</td><td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ $c->product_name }}</td><td class="px-4 py-3 text-slate-600">{{ $c->qty }} {{ $c->unit }}</td><td class="px-4 py-3 text-right"><button wire:click="deleteConsumption({{ $c->id }})" wire:confirm="删除该记录？" class="text-rose-500 hover:text-rose-600">删除</button></td></tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-400">暂无消耗记录</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 库存 --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-700">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">库存（采购入库增加 · 生产消耗扣减）</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400"><tr><th class="px-4 py-3">产品/原料</th><th class="px-4 py-3">数量</th><th class="px-4 py-3">单位</th><th class="px-4 py-3">最近更新</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($inventories as $inv)
                            <tr><td class="px-4 py-3 text-slate-800 dark:text-slate-100">{{ $inv->product_name }}</td><td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ number_format($inv->qty,2) }}</td><td class="px-4 py-3 text-slate-600">{{ $inv->unit ?? '—' }}</td><td class="px-4 py-3 text-slate-500">{{ $inv->last_updated ? $inv->last_updated->format('Y-m-d H:i') : '—' }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-400">暂无库存</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 应收账款明细 --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-700">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">应收账款明细（未结款销售订单）</h3>
                <p class="mt-0.5 text-xs text-slate-400">含「已发货」「已对账」但尚未结款的订单；推进到「已结款」后自动移出并计入收入</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400"><tr><th class="px-4 py-3">客户</th><th class="px-4 py-3">订单号</th><th class="px-4 py-3">状态</th><th class="px-4 py-3">金额</th><th class="px-4 py-3">逾期天数</th><th class="px-4 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($receivableOrders as $r)
                            <tr>
                                <td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ $r['customer_name'] }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $r['order_no'] }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $r['status_label'] }}</td>
                                <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">¥{{ number_format($r['amount'], 2) }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $r['days'] }} 天</td>
                                <td class="px-4 py-3 text-right"><a href="{{ url('/orders/'.$r['id'].'/edit') }}" class="text-brand-600 hover:text-brand-700 dark:text-brand-400">查看 ›</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-6 text-center text-sm text-slate-400">暂无未结款应收 👍</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

    </div>
</div>
