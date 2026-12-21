{{-- 基本信息 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">收货信息</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="sm:col-span-2 lg:col-span-3">
            <label class="field-label">选择客户（从客户库带出信息，留空可手填）</label>
            <select class="field-input max-w-full truncate" wire:model="selectedCustomerId">
                <option value="">— 手动输入 / 不在客户库 —</option>
                @foreach ($customerOptions as $opt)
                    <option value="{{ $opt->id }}" @selected($selectedCustomerId == $opt->id)>{{ $opt->name }}@if($opt->code)（{{ $opt->code }}）@endif</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2 lg:col-span-3">
            <label class="field-label">关联订单（可选，自动带出客户与明细）</label>
            <select class="field-input max-w-full truncate" wire:model="selectedOrderId">
                <option value="">— 不关联订单 —</option>
                @foreach ($saleOrders as $o)
                    <option value="{{ $o->id }}" @selected($selectedOrderId == $o->id)>{{ $o->order_no }}</option>
                @endforeach
            </select>
        </div>
        @if($docId)
        <div class="sm:col-span-2 lg:col-span-3">
            @if(! empty($linkedOrder))
                {{-- v5.9.0：已关联订单 → 只给入口，不再显示「生成销售订单」按钮（防重复建单） --}}
                <div class="flex flex-wrap items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                    <span class="font-medium">已关联订单：</span>
                    <a href="{{ route('orders.edit', $linkedOrder->id) }}" class="act-pill act-pill-success">订单 {{ $linkedOrder->order_no }} 查看 ↗</a>
                    <span class="text-xs text-slate-400">保存本送货单后，该订单会自动变为「已发货」；无需再生成订单。</span>
                </div>
            @else
                <button type="button" wire:click="generateOrderFromDelivery"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                    ⇨ 生成销售订单（已发货）
                </button>
                <span class="field-help">这张送货单还没关联订单：点此按本次送货明细补一张「已发货」销售订单，并自动关联。</span>
            @endif
        </div>
        @endif
        <div>
            <label class="field-label">客户名称</label>
            <input class="field-input" wire:model="data.customer_name" value="{{ $data['customer_name'] ?? '' }}">
        </div>
        <div class="sm:col-span-2">
            <label class="field-label">收货地址</label>
            <input class="field-input" wire:model="data.customer_address" value="{{ $data['customer_address'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">收货人</label>
            <input class="field-input" wire:model="data.receiver" value="{{ $data['receiver'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">电话</label>
            <input class="field-input" wire:model="data.phone" value="{{ $data['phone'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">承运 / 物流</label>
            <input class="field-input" wire:model="data.logistics" value="{{ $data['logistics'] ?? '' }}" placeholder="例如：德邦 / 自提">
        </div>
        <div>
            <label class="field-label">出具日期</label>
            <input type="date" class="field-input" wire:model="issuedDate" value="{{ $issuedDate ?? '' }}">
        </div>
    </div>
</section>

{{-- 交付明细 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="mb-4 flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">交付明细</h3>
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
                    <th class="px-2 py-2 text-left">单位</th>
                    <th class="px-2 py-2 text-left">单价</th>
                    <th class="px-2 py-2 text-left">金额</th>
                    <th class="px-2 py-2 text-left">备注</th>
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
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">单位</span><input class="field-input" wire:model="data.items.{{ $i }}.unit" value="{{ $it['unit'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">单价</span><input class="field-input" wire:model="data.items.{{ $i }}.price" value="{{ $it['price'] ?? '' }}" inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">金额</span><input class="field-input" wire:model="data.items.{{ $i }}.amount" value="{{ $it['amount'] ?? '' }}" inputmode="decimal"></td>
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
</section>

{{-- 发货信息 & 备注 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">发货人</label>
            <input class="field-input" wire:model="data.shipper" value="{{ $data['shipper'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">备注 / 责任说明 <span class="font-normal text-slate-400">（收货验收、责任划分等，可按需修改）</span></label>
            <textarea class="field-input" rows="4" wire:model="data.remark">{{ $data['remark'] ?? '' }}</textarea>
        </div>
    </div>
</section>
