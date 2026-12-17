{{-- 对账基本信息 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">对账基本信息</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label">选择客户（从客户库带出信息，留空可手填）</label>
            <select class="field-input max-w-full truncate" wire:model="selectedCustomerId">
                <option value="">— 手动输入 / 不在客户库 —</option>
                @foreach ($customerOptions as $opt)
                    <option value="{{ $opt->id }}" @selected($selectedCustomerId == $opt->id)>{{ $opt->name }}@if($opt->code)（{{ $opt->code }}）@endif</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label">对账周期起</label>
            <input type="date" class="field-input" wire:model="data.period_start" value="{{ $data['period_start'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">对账周期止</label>
            <input type="date" class="field-input" wire:model="data.period_end" value="{{ $data['period_end'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">对账日期</label>
            <input type="date" class="field-input" wire:model="data.doc_date" value="{{ $data['doc_date'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">期初累计应付(元)</label>
            <input class="field-input" wire:model="data.opening" value="{{ $data['opening'] ?? '0.00' }}" placeholder="0.00">
        </div>
        <div>
            <label class="field-label">客户名称</label>
            <input class="field-input" wire:model="data.customer_name" value="{{ $data['customer_name'] ?? '' }}">
        </div>
        <div class="sm:col-span-3">
            <label class="field-label">客户地址</label>
            <input class="field-input" wire:model="data.customer_address" value="{{ $data['customer_address'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">联系人</label>
            <input class="field-input" wire:model="data.customer_contact" value="{{ $data['customer_contact'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">联系电话</label>
            <input class="field-input" wire:model="data.customer_phone" value="{{ $data['customer_phone'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">本月付款金额(元)</label>
            <input class="field-input" wire:model="data.payment_made" value="{{ $data['payment_made'] ?? '0.00' }}" placeholder="0.00">
        </div>
    </div>
    <p class="field-help">累计应付 = 期初累计 + 本月发生 − 本月付款，保存时自动计算并生成大写金额。</p>
</section>

{{-- 对账明细 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="mb-4 flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">对账明细</h3>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="generateStatementItems"
                    class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-700">
                ⇩ 生成本期明细
            </button>
            <button type="button" wire:click="settleStatement"
                    class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700"
                    title="将本期已对账订单推进为已结款，并自动写入记账模块">
                ✓ 标记已结款
            </button>
            <button type="button" wire:click="addItem('items')"
                    class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20 dark:bg-brand-500/20 dark:text-brand-300">
                + 添加明细
            </button>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400">
                <tr>
                    <th class="px-2 py-2 text-left">选产品</th>
                    <th class="px-2 py-2 text-left">订单日期</th>
                    <th class="px-2 py-2 text-left">品名</th>
                    <th class="px-2 py-2 text-left">订单号</th>
                    <th class="px-2 py-2 text-left">出货日期</th>
                    <th class="px-2 py-2 text-left">数量</th>
                    <th class="px-2 py-2 text-left">单位</th>
                    <th class="px-2 py-2 text-left">单价(含税)</th>
                    <th class="px-2 py-2 text-left">总金额</th>
                    <th class="px-2 py-2 text-left">到期日</th>
                    <th class="px-2 py-2 text-left">备注</th>
                    <th class="px-2 py-2"></th>
                </tr>
            </thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['items'] ?? []) as $i => $it)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">选产品</span>
                            <select class="field-input w-full max-w-full truncate text-base" wire:model="data.items.{{ $i }}.product_id" wire:change="applyProduct({{ $i }}, $event.target.value)">
                                <option value="">— 手填 —</option>
                                @foreach ($productOptions as $po)
                                    <option value="{{ $po->id }}" @selected(($it['product_id'] ?? '') == $po->id)>{{ $po->name }}@if($po->code)（{{ $po->code }}）@endif</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">订单日期</span><input class="field-input" wire:model="data.items.{{ $i }}.order_date" value="{{ $it['order_date'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">品名</span><input class="field-input" wire:model="data.items.{{ $i }}.name" value="{{ $it['name'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">订单号</span><input class="field-input" wire:model="data.items.{{ $i }}.order_no" value="{{ $it['order_no'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">出货日期</span><input class="field-input" wire:model="data.items.{{ $i }}.ship_date" value="{{ $it['ship_date'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">数量</span><input class="field-input" wire:model="data.items.{{ $i }}.qty" value="{{ $it['qty'] ?? '' }}" inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">单位</span><input class="field-input" wire:model="data.items.{{ $i }}.unit" value="{{ $it['unit'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">单价(含税)</span><input class="field-input" wire:model="data.items.{{ $i }}.price" value="{{ $it['price'] ?? '' }}" inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">总金额</span><input class="field-input bg-slate-50 dark:bg-slate-900" wire:model="data.items.{{ $i }}.amount" value="{{ $it['amount'] ?? '' }}" readonly inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">到期日</span><input class="field-input" wire:model="data.items.{{ $i }}.due_date" value="{{ $it['due_date'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">备注</span><input class="field-input" wire:model="data.items.{{ $i }}.remark" value="{{ $it['remark'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right">
                            <button type="button" wire:click="removeItem('items', {{ $i }})"
                                    class="text-rose-400 hover:text-rose-600" title="删除此行">✕</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="field-help">总金额 = 数量 × 单价(含税)，保存时自动计算。</p>
</section>

{{-- 备注 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div>
        <label class="field-label">备注</label>
        <textarea class="field-input" rows="3" wire:model="data.remark">{{ $data['remark'] ?? '' }}</textarea>
    </div>
</section>
