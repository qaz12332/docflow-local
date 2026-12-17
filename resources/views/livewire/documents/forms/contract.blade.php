{{-- 合同双方 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">合同双方</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label class="field-label">选择客户（作为甲方，自动带出名称/地址/代表，留空可手填）</label>
            <select class="field-input max-w-full truncate" wire:model="selectedCustomerId">
                <option value="">— 手动输入 / 不在客户库 —</option>
                @foreach ($customerOptions as $opt)
                    <option value="{{ $opt->id }}" @selected($selectedCustomerId == $opt->id)>{{ $opt->name }}@if($opt->code)（{{ $opt->code }}）@endif</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="field-label">关联报价单（可选，自动带出甲方与明细）</label>
            <select class="field-input max-w-full truncate" wire:model="selectedQuotationId">
                <option value="">— 不关联报价单 —</option>
                @foreach ($quotationOptions as $q)
                    <option value="{{ $q->id }}" @selected($selectedQuotationId == $q->id)>{{ $q->doc_no }}</option>
                @endforeach
            </select>
        </div>
        @if($docId)
        <div class="sm:col-span-2">
            <button type="button" wire:click="generateOrderFromContract"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                ⇨ 生成销售订单（草稿）
            </button>
            <span class="field-help">根据本合同标的明细，一键生成一张草稿销售订单。</span>
        </div>
        @endif
        <div>
            <label class="field-label">甲方（客户）名称</label>
            <input class="field-input" wire:model="data.party_a_name" value="{{ $data['party_a_name'] ?? '' }}">
        </div>
        <div class="sm:col-span-2">
            <label class="field-label">甲方地址</label>
            <input class="field-input" wire:model="data.party_a_address" value="{{ $data['party_a_address'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">甲方法定代表人 / 代表</label>
            <input class="field-input" wire:model="data.party_a_rep" value="{{ $data['party_a_rep'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">签订日期</label>
            <input type="date" class="field-input" wire:model="issuedDate" value="{{ $issuedDate ?? '' }}">
        </div>
    </div>
</section>

{{-- 标的明细 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="mb-4 flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">标的明细</h3>
        <button type="button" wire:click="addItem"
                class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20 dark:bg-brand-500/20 dark:text-brand-300">
            + 添加产品
        </button>
    </div>

    <div class="overflow-x-auto">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400">
                <tr>
                    <th class="px-2 py-2 text-left">选产品</th>
                    <th class="px-2 py-2 text-left">产品名称</th>
                    <th class="px-2 py-2 text-left">规格</th>
                    <th class="px-2 py-2 text-left">数量</th>
                    <th class="px-2 py-2 text-left">单价</th>
                    <th class="px-2 py-2 text-left">金额</th>
                    <th class="px-2 py-2"></th>
                </tr>
            </thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['items'] ?? []) as $i => $it)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">选产品</span>
                            @include('livewire.documents.partials.product-picker', ['i' => $i, 'it' => $it])
                        </td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">产品名称</span><input class="field-input" wire:model="data.items.{{ $i }}.name" value="{{ $it['name'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">规格</span><input class="field-input" wire:model="data.items.{{ $i }}.spec" value="{{ $it['spec'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">数量</span><input class="field-input" wire:model="data.items.{{ $i }}.qty" value="{{ $it['qty'] ?? '' }}" inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">单价</span><input class="field-input" wire:model="data.items.{{ $i }}.price" value="{{ $it['price'] ?? '' }}" inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">金额</span><input class="field-input bg-slate-50 dark:bg-slate-900" wire:model="data.items.{{ $i }}.amount" value="{{ $it['amount'] ?? '' }}" readonly inputmode="decimal"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right">
                            <button type="button" wire:click="removeItem('items', {{ $i }})"
                                    class="text-rose-400 hover:text-rose-600" title="删除此行">✕</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="field-help">金额 = 数量 × 单价，保存时自动计算。</p>
</section>

{{-- 条款 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">币种</label>
            <input class="field-input" wire:model="data.currency" value="{{ $data['currency'] ?? '' }}" placeholder="¥">
        </div>
        <div>
            <label class="field-label">交货期</label>
            <textarea class="field-input" rows="2" wire:model="data.delivery_term" placeholder="例如：收到预付款后 7-15 个工作日内发货">{{ $data['delivery_term'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">付款方式</label>
            <div class="flex flex-wrap gap-2 mb-2">
                @php
                    $paymentOptions = [
                        'prepay_50'   => '预付 50%',
                        'prepay_100'  => '预付 100%（全款）',
                        'monthly_30'  => '月结 30 天',
                        'custom'      => '自定义',
                    ];
                @endphp
                @foreach ($paymentOptions as $val => $label)
                    <button type="button" wire:click="$set('data.payment', '{{ $val }}')"
                            class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-semibold transition
                            {{ ($data['payment'] ?? '') == $val
                                ? 'border-brand-600 bg-brand-600 text-white shadow-sm'
                                : 'border-slate-200 text-slate-600 hover:border-brand-400 hover:text-brand-600 dark:border-slate-600 dark:text-slate-400' }}">
                        @if(($data['payment'] ?? '') == $val)<span aria-hidden="true">✓</span>@endif
                        {{ $label }}
                    </button>
                @endforeach
            </div>
            @if(($data['payment'] ?? '') == 'custom')
            <textarea class="field-input" rows="2" wire:model="data.payment_custom" placeholder="输入自定义付款方式...">{{ $data['payment_custom'] ?? '' }}</textarea>
            @endif
        </div>
        <div>
            <label class="field-label">法律条款（质量保证 / 违约责任 / 争议解决 / 其他约定）<span class="font-normal text-slate-400">（已预设标准模板，可按需修改）</span></label>
            <textarea class="field-input" rows="14" wire:model="data.legal_clauses">{{ $data['legal_clauses'] ?? '' }}</textarea>
        </div>
    </div>
</section>
