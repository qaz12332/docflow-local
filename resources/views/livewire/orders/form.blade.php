<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-3 text-sm text-slate-400">
                <a href="{{ route('orders.index') }}" class="hover:text-brand-500">← 订单跟进</a>
                @if ($sourceDoc)
                    {{-- v5.10.0：返回来源单据（合同 / 送货单等） --}}
                    <a href="{{ route('documents.edit', $sourceDoc->id) }}" class="hover:text-brand-500">← 返回{{ $sourceDoc->typeLabel() }} {{ $sourceDoc->doc_no }}</a>
                @endif
            </div>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $orderId ? '编辑订单' : '新增订单' }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">订单号：{{ $order_no ?: '保存后自动生成' }}</p>
        </div>
        @if ($orderId && $type === 'sale')
            <div class="flex flex-wrap items-center gap-2">
                @if ($deliveryDoc)
                    {{-- v5.9.0：送货单已生成 → 只给入口，不再显示「生成送货单」按钮（防重复建单） --}}
                    <a href="{{ route('documents.edit', $deliveryDoc->id) }}" class="act-pill act-pill-success">送货单 {{ $deliveryDoc->doc_no }} 已生成 ↗</a>
                @else
                    <button type="button" wire:click="generateDelivery"
                            class="magnetic rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-700 shadow-sm transition hover:bg-emerald-100 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300"
                            title="根据此订单一键生成送货单（关联本订单，保存后自动推进为已发货）">
                        🚚 生成送货单
                    </button>
                @endif
            </div>
        @elseif (! $orderId && $type === 'sale')
            <p class="text-sm text-slate-400">保存后可在本页生成送货单</p>
        @endif
    </div>

    @if ($orderId && $type === 'sale' && ! empty($flowSteps))
        {{-- v5.10.0：流程步骤条（报价 → 合同 → 订单 → 送货 → 对账 → 结款） --}}
        <x-flow-steps :steps="$flowSteps" />
    @endif

    @if ($orderId && $type === 'sale' && $nextStepHint !== '')
        {{-- v5.9.0：按订单状态提示下一步；v5.10.0：直达对账/结款 --}}
        <div class="mb-5 flex flex-wrap items-center gap-2 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:border-brand-800 dark:bg-brand-900/20 dark:text-brand-300">
            <span>{{ $nextStepHint }}</span>
            @if ($status === 'shipped')
                <a href="{{ $statementCreateUrl }}" class="act-pill act-pill-brand">去新建对账单 →</a>
            @elseif ($status === 'reconciled')
                @if ($statementDoc)
                    <a href="{{ route('documents.edit', $statementDoc->id) }}" class="act-pill act-pill-brand">打开对账单去结款 →</a>
                @else
                    <a href="{{ $statementCreateUrl }}" class="act-pill act-pill-brand">去新建对账单 →</a>
                @endif
            @endif
        </div>
    @endif

    @if (session('notify'))
        {{-- v5.9.0：保存后停在详情页，提示条在本页也展示（原先仅列表页展示） --}}
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    <form wire:submit.prevent="save" class="space-y-6 pb-24 md:pb-0">
        {{-- 基本信息 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">订单信息</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="field-label">订单类型</label>
                    <select class="field-input max-w-full truncate" wire:model="type">
                        <option value="sale" {{ $type == 'sale' ? 'selected' : '' }}>销售订单</option>
                        <option value="purchase" {{ $type == 'purchase' ? 'selected' : '' }}>采购订单</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">订单状态</label>
                    <select class="field-input max-w-full truncate" wire:model="status">
                        <option value="draft" {{ $status == 'draft' ? 'selected' : '' }}>草稿</option>
                        <option value="shipped" {{ $status == 'shipped' ? 'selected' : '' }}>已发货</option>
                        <option value="reconciled" {{ $status == 'reconciled' ? 'selected' : '' }}>已对账</option>
                        <option value="settled" {{ $status == 'settled' ? 'selected' : '' }}>已结款</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">客户</label>
                    <select class="field-input max-w-full truncate" wire:model="customer_id">
                        <option value="">（无 / 供应商）</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" {{ $customer_id == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label">下单日期</label>
                    <input type="date" class="field-input" wire:model="order_date" value="{{ $order_date }}">
                </div>
                <div>
                    <label class="field-label">客户单号（选填，客户自己的订单号/PO）</label>
                    <input class="field-input" wire:model="customer_order_no" value="{{ $customer_order_no }}" placeholder="如 PO-2026-001">
                </div>
                <div>
                    <label class="field-label">客户订单日期（选填，客户发单日）</label>
                    <input type="date" class="field-input" wire:model="customer_order_date" value="{{ $customer_order_date }}">
                </div>
                <div>
                    <label class="field-label">交货日期</label>
                    <input type="date" class="field-input" wire:model="delivery_date" value="{{ $delivery_date }}">
                </div>
                <div>
                    <label class="field-label">订单号（可留空自动生成）</label>
                    <input class="field-input" wire:model="order_no" value="{{ $order_no }}" placeholder="如 XS-2026-0001">
                </div>
            </div>
        </section>

        {{-- 来源文档（订单由报价单/送货单生成，体现联动） --}}
        @if ($sourceDoc)
            <section class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm dark:border-emerald-800 dark:bg-emerald-900/20">
                <div class="flex flex-wrap items-center gap-2 text-sm text-emerald-800 dark:text-emerald-300">
                    <span class="font-semibold">来源文档：</span>
                    <a href="{{ route('documents.print', $sourceDoc->id) }}" target="_blank"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-white px-3 py-1.5 font-medium text-emerald-700 hover:border-emerald-500 hover:text-emerald-800 dark:border-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200">
                        <span class="inline-block h-2 w-2 rounded-full bg-emerald-500"></span>
                        {{ $sourceDoc->typeLabel() }} · {{ $sourceDoc->doc_no }}
                    </a>
                    <span class="text-emerald-600/80 dark:text-emerald-400/80">（本订单由该文档生成）</span>
                </div>
            </section>
        @endif

        {{-- 明细 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">订单明细</h3>
                <button type="button" wire:click="addItem"
                        class="magnetic rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700">
                    + 添加行
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="block w-full min-w-0 md:table md:min-w-[640px] text-left text-sm">
                    <thead class="hidden md:table-header-group bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                        <tr>
                            <th class="px-2 py-2">选产品</th>
                            <th class="px-2 py-2">产品名称</th>
                            <th class="px-2 py-2">规格</th>
                            <th class="px-2 py-2">数量</th>
                            <th class="px-2 py-2">单位</th>
                            <th class="px-2 py-2">单价</th>
                            <th class="px-2 py-2">小计</th>
                            <th class="px-2 py-2">备注</th>
                            <th class="px-2 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="block md:table-row-group">
                        @foreach ($items as $i => $it)
                            <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                                <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">选产品</span>
                                    <select class="field-input w-full max-w-full truncate text-base" wire:model="items.{{ $i }}.product_id" wire:change="applyProduct({{ $i }}, $event.target.value)">
                                        <option value="">— 手填 —</option>
                                        @foreach ($productOptions as $po)
                                            <option value="{{ $po->id }}" @selected(($it['product_id'] ?? '') == $po->id)>{{ $po->name }}@if($po->code)（{{ $po->code }}）@endif</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">产品名称</span><input class="field-input" wire:model="items.{{ $i }}.product_name" value="{{ $it['product_name'] ?? '' }}"></td>
                                <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">规格</span><input class="field-input" wire:model="items.{{ $i }}.spec" value="{{ $it['spec'] ?? '' }}"></td>
                                <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">数量</span><input class="field-input" wire:model="items.{{ $i }}.qty" value="{{ $it['qty'] ?? '' }}" inputmode="decimal"></td>
                                <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">单位</span><input class="field-input" wire:model="items.{{ $i }}.unit" value="{{ $it['unit'] ?? '' }}"></td>
                                <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">单价</span><input class="field-input" wire:model="items.{{ $i }}.unit_price" value="{{ $it['unit_price'] ?? '' }}" inputmode="decimal"></td>
                                <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">小计</span><input class="field-input bg-slate-50 dark:bg-slate-900" value="{{ $it['subtotal'] ?? '0.00' }}" readonly></td>
                                <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">备注</span><input class="field-input" wire:model="items.{{ $i }}.remark" value="{{ $it['remark'] ?? '' }}"></td>
                                <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right">
                                    <button type="button" wire:click="removeItem({{ $i }})" class="text-rose-500 hover:text-rose-600">删除</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3 text-right text-sm text-slate-500 dark:text-slate-400">
                合计金额：<span class="text-base font-bold text-slate-900 dark:text-white">¥{{ $total_amount_display }}</span>
            </div>
        </section>

        <section>
            <label class="field-label">备注</label>
            <textarea rows="3" class="field-input" wire:model="remark">{{ $remark }}</textarea>
        </section>

        @if ($orderId && $documents->isNotEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">关联文档（{{ $documents->count() }}）</h3>
                <div class="flex flex-wrap gap-3">
                    @foreach ($documents as $doc)
                        <a href="{{ route('documents.print', $doc->id) }}" target="_blank"
                           class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-700 transition hover:border-brand-400 hover:text-brand-700 dark:border-slate-700 dark:text-slate-200 dark:hover:text-brand-300">
                            <span class="inline-block h-2 w-2 rounded-full bg-brand-500"></span>
                            <span>{{ $doc->typeLabel() }} · {{ $doc->doc_no }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="mobile-action-bar fixed bottom-0 inset-x-0 z-40 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur md:static md:bg-transparent md:px-0 md:pb-0 md:pt-5 md:shadow-none md:backdrop-blur-none dark:border-slate-700 dark:bg-slate-900/95 md:dark:bg-transparent">
            <button type="submit" class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                保存
            </button>
            <a href="{{ route('orders.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                取消
            </a>
        </div>
    </form>
</div>
