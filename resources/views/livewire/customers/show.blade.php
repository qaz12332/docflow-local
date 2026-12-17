<div>
    {{-- 头部 --}}
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('customers.index') }}" class="text-sm text-slate-400 hover:text-brand-500">← 客户管理</a>
            <h2 class="mt-1 max-w-full truncate text-2xl font-bold text-slate-900 dark:text-white" title="{{ $customer->name }}">{{ $customer->name }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ $customer->code ? '编号 '.$customer->code.' · ' : '' }}{{ $customer->category ?? '未分类' }}
                @if($customer->level)· {{ $customer->level }} @endif
            </p>
        </div>
        <a href="{{ route('customers.edit', $customer->id) }}"
           class="magnetic rounded-xl border border-brand-600 px-4 py-2.5 text-sm font-semibold text-brand-600 hover:bg-brand-50 dark:hover:bg-brand-900/30">
            编辑客户
        </a>
    </div>

    {{-- 快捷开单：基于该客户一键生成常用单据，自动带出抬头与联系方式 --}}
    <div class="mb-6 flex flex-wrap gap-2">
        <a href="{{ route('documents.create', ['type' => 'quotation', 'customer' => $customer->id]) }}"
           class="magnetic rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">＋ 新建报价单</a>
        <a href="{{ route('documents.create', ['type' => 'delivery', 'customer' => $customer->id]) }}"
           class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">＋ 新建送货单</a>
        <a href="{{ route('documents.create', ['type' => 'contract', 'customer' => $customer->id]) }}"
           class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">＋ 新建合同</a>
        <a href="{{ route('documents.create', ['type' => 'statement', 'customer' => $customer->id]) }}"
           class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">＋ 新建对账单</a>
        <a href="{{ route('documents.create', ['type' => 'purchase', 'customer' => $customer->id]) }}"
           class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">＋ 新建采购订单</a>
    </div>

    {{-- 客户信息 --}}
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <div class="field-label">联系人</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $customer->contact_name ?? '—' }}</div>
            </div>
            <div>
                <div class="field-label">电话</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $customer->phone ?? '—' }}</div>
            </div>
            <div>
                <div class="field-label">邮箱</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $customer->email ?? '—' }}</div>
            </div>
            <div>
                <div class="field-label">信用额度</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $customer->credit_limit !== null ? '¥'.number_format($customer->credit_limit,2) : '—' }}</div>
            </div>
            <div class="sm:col-span-2 lg:col-span-4">
                <div class="field-label">营业执照地址（注册地址）</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $customer->address ?? '—' }}</div>
            </div>
            @if($customer->shipping_address)
            <div class="sm:col-span-2 lg:col-span-4">
                <div class="field-label">收货地址</div>
                <div class="mt-1 text-sm text-brand-600 dark:text-brand-400">{{ $customer->shipping_address }}</div>
            </div>
            @endif
            @if($customer->remark)
                <div class="sm:col-span-2 lg:col-span-4">
                    <div class="field-label">备注</div>
                    <div class="mt-1 whitespace-pre-line text-sm text-slate-700 dark:text-slate-200">{{ $customer->remark }}</div>
                </div>
            @endif
        </div>
    </section>

    {{-- 开票资料 --}}
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">开票资料</h3>
        @if($customer->tax_number || $customer->bank_name || $customer->bank_account)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @if($customer->tax_number)
            <div>
                <div class="field-label">统一社会信用代码 / 税号</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200 font-mono">{{ $customer->tax_number }}</div>
            </div>
            @endif
            @if($customer->bank_name)
            <div>
                <div class="field-label">开户行</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $customer->bank_name }}</div>
            </div>
            @endif
            @if($customer->bank_account)
            <div class="sm:col-span-2">
                <div class="field-label">银行账号</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200 font-mono">{{ $customer->bank_account }}</div>
            </div>
            @endif
        </div>
        @else
        <p class="text-sm text-slate-400">暂无开票资料，可在编辑客户时补充。</p>
        @endif
    </section>

    {{-- 证件文件 --}}
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">证件文件（{{ $customerFiles->count() }}）</h3>
        @forelse($customerFiles as $file)
        <div class="mb-2">
            <x-file-preview-links
                :url="$file->url()"
                :file-name="$file->file_name"
                :type-label="$file->typeLabel()"
                :previewable="$file->isPreviewable()"
                :size="$file->file_size"
            />
        </div>
        @empty
        <p class="text-sm text-slate-400">暂无上传的证件文件。可在编辑客户时上传营业执照、开票资料等。</p>
        @endforelse
    </section>

    {{-- 关联文档 --}}
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3 dark:border-slate-700">
            <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">关联文档（{{ $documents->total() }}）</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-5 py-2">类型</th>
                        <th class="px-5 py-2">编号</th>
                        <th class="px-5 py-2">标题</th>
                        <th class="px-5 py-2">出具日期</th>
                        <th class="px-5 py-2 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($documents as $doc)
                        @php $meta = $allTypes[$doc->type] ?? []; @endphp
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-5 py-2.5">
                                <span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">{{ $meta['label'] ?? $doc->type }}</span>
                            </td>
                            <td class="px-5 py-2.5 font-medium text-slate-800 dark:text-slate-100">{{ $doc->doc_no }}</td>
                            <td class="max-w-[240px] px-5 py-2.5 text-slate-600 dark:text-slate-300"><span class="block truncate" title="{{ $doc->title }}">{{ $doc->title }}</span></td>
                            <td class="px-5 py-2.5 text-slate-500 dark:text-slate-400">{{ $doc->issued_date ?? '—' }}</td>
                            <td class="px-5 py-2.5 text-right">
                                <div class="flex justify-end gap-3">
                                    <a href="{{ route('documents.print', $doc->id) }}" target="_blank" class="text-brand-600 hover:text-brand-700 dark:text-brand-400">预览/打印</a>
                                    <a href="{{ route('documents.edit', $doc->id) }}" class="text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-8 text-center text-sm text-slate-400">暂无关联文档。去「文件生成」创建并选择该客户即可自动关联。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())
            <div class="px-5 py-3">{{ $documents->links() }}</div>
        @endif
    </section>

    {{-- 关联订单 --}}
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="border-b border-slate-100 px-5 py-3 dark:border-slate-700">
            <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">关联订单（{{ $orders->count() }}）</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-5 py-2">订单号</th>
                        <th class="px-5 py-2">类型</th>
                        <th class="px-5 py-2">状态</th>
                        <th class="px-5 py-2">订单日期</th>
                        <th class="px-5 py-2">金额</th>
                        <th class="px-5 py-2 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($orders as $o)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-5 py-2.5 font-medium text-slate-800 dark:text-slate-100">{{ $o->order_no }}</td>
                            <td class="px-5 py-2.5 text-slate-600 dark:text-slate-300">{{ $o->type === 'purchase' ? '采购' : '销售' }}</td>
                            <td class="px-5 py-2.5">
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-300">{{ \App\Models\Order::statusLabel($o->status) }}</span>
                            </td>
                            <td class="px-5 py-2.5 text-slate-500 dark:text-slate-400">{{ $o->order_date ?? '—' }}</td>
                            <td class="px-5 py-2.5 text-slate-600 dark:text-slate-300">{{ $o->total_amount !== null ? '¥'.number_format($o->total_amount,2) : '—' }}</td>
                            <td class="px-5 py-2.5 text-right">
                                <a href="{{ route('orders.edit', $o->id) }}" class="text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-sm text-slate-400">暂无关联订单。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- 销售记录 --}}
    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="border-b border-slate-100 px-5 py-3 dark:border-slate-700">
            <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">销售记录（{{ $sales->count() }}）</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-5 py-2">日期</th>
                        <th class="px-5 py-2">金额</th>
                        <th class="px-5 py-2">关联订单</th>
                        <th class="px-5 py-2">备注</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($sales as $s)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-5 py-2.5 text-slate-500 dark:text-slate-400">{{ $s->record_date ?? '—' }}</td>
                            <td class="px-5 py-2.5 font-medium text-slate-800 dark:text-slate-100">{{ $s->amount !== null ? '¥'.number_format($s->amount,2) : '—' }}</td>
                            <td class="px-5 py-2.5 text-slate-600 dark:text-slate-300">{{ $s->order_id ? '已关联' : '—' }}</td>
                            <td class="max-w-[200px] px-5 py-2.5 text-slate-500 dark:text-slate-400"><span class="block truncate" title="{{ $s->remark ?? '' }}">{{ $s->remark ?? '' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-8 text-center text-sm text-slate-400">暂无销售记录。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
