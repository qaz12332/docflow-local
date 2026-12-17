<div>
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-slate-900 dark:text-white">文件资源</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">生成文档 + 客户证件文件，按类型 / 编号 / 标题检索</p>
    </div>

    {{-- 检索 --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <input type="text" wire:model.live="search" placeholder="搜索文件编号 / 标题 / 文件名"
               class="field-input w-72" wire:loading.class="opacity-60">
        <select wire:model.live="filterType" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部类型</option>
            @foreach ($allTypes as $key => $t)
                @if(!empty($t['enabled']))
                    <option value="{{ $key }}">{{ $t['label'] }}</option>
                @endif
            @endforeach
        </select>
        <select wire:model.live="filterCustomer" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部客户</option>
            @foreach ($customers as $cust)
                <option value="{{ $cust->id }}">{{ $cust->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="filterSource" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部来源</option>
            <option value="document">生成文档</option>
            <option value="customer_file">客户证件</option>
        </select>
        <button wire:click="exportCsv" wire:loading.attr="disabled"
                class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-1.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
            <span wire:loading.remove>⬇ 导出文档</span>
            <span wire:loading>导出中…</span>
        </button>
    </div>

    {{-- ── 生成文档表格 ── --}}
    @if($filterSource == '' || $filterSource == 'document')
    <h3 class="mb-3 text-sm font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wide">生成文档（{{ $docs->total() }}）</h3>
    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <table class="w-full min-w-[860px] text-sm text-slate-700 dark:text-slate-200">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold">类型</th>
                    <th class="px-4 py-3 text-left font-semibold">单号</th>
                    <th class="px-4 py-3 text-left font-semibold">标题</th>
                    <th class="px-4 py-3 text-left font-semibold">往来方</th>
                    <th class="px-4 py-3 text-left font-semibold">签发日期</th>
                    <th class="px-4 py-3 text-right font-semibold">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse ($docs as $doc)
                    @php
                        $meta = $allTypes[$doc->type] ?? [];
                        $customer = $doc->data['customer_name'] ?? ($doc->data['party_a_name'] ?? ($doc->data['supplier_name'] ?? ($doc->customer?->name ?? '—')));
                    @endphp
                    <tr class="transition hover:bg-slate-50 dark:hover:bg-slate-800/40">
                        <td class="px-4 py-3 align-middle">
                            <span class="inline-flex items-center rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
                                {{ $meta['label'] ?? $doc->type }}
                            </span>
                        </td>
                        <td class="px-4 py-3 align-middle font-medium text-slate-900 dark:text-white">{{ $doc->doc_no }}</td>
                        <td class="px-4 py-3 align-middle max-w-[280px] truncate" title="{{ $doc->title }}">{{ $doc->title }}</td>
                        <td class="max-w-[220px] px-4 py-3 align-middle text-slate-500 dark:text-slate-400"><span class="block truncate" title="{{ $customer }}">{{ $customer }}</span></td>
                        <td class="px-4 py-3 align-middle text-slate-500 dark:text-slate-400 whitespace-nowrap">{{ $doc->issued_date?->format('Y-m-d') ?? '—' }}</td>
                        <td class="px-4 py-3 align-middle text-right whitespace-nowrap">
                            <a href="{{ route('documents.print', $doc->id) }}" target="_blank"
                               class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-brand-600 transition hover:bg-brand-50 dark:text-brand-400 dark:hover:bg-brand-900/30">打印</a>
                            <a href="{{ route('documents.email', $doc->id) }}"
                               class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-brand-600 transition hover:bg-brand-50 dark:text-brand-400 dark:hover:bg-brand-900/30">发邮件</a>
                            <a href="{{ route('documents.edit', $doc->id) }}"
                               class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-700/50">编辑</a>
                            @if($doc->type === 'contract' || $doc->type === 'delivery')
                                @if($doc->generatedOrders->isNotEmpty())
                                    <a href="{{ route('orders.edit', $doc->generatedOrders->first()->id) }}"
                                       class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-emerald-600 transition hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-900/20">已生成订单 ↗</a>
                                @elseif($doc->type === 'delivery' && $doc->order_id)
                                    <a href="{{ route('orders.edit', $doc->order_id) }}"
                                       class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-emerald-600 transition hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-900/20">已生成订单 ↗</a>
                                @else
                                    <button type="button" wire:click="createOrderFromDoc({{ $doc->id }})" wire:confirm="确认从 {{ $doc->doc_no }} 生成销售订单？"
                                            class="inline-flex items-center rounded-lg bg-brand-600 px-2.5 py-1 text-xs font-medium text-white transition hover:bg-brand-700">生成订单</button>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8">
                            <x-empty-state icon="folder-open">
                                没有匹配的生成文档。去「文件生成」创建报价单、合同、送货单等业务单据吧。
                            </x-empty-state>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($docs->hasPages())
        <div class="mt-4">{{ $docs->links() }}</div>
    @endif
    @endif

    {{-- ── 客户证件文件表格 ── --}}
    @if($filterSource == '' || $filterSource == 'customer_file')
    <h3 class="mb-3 mt-8 text-sm font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wide">客户证件文件（{{ $custFiles->total() }}）</h3>
    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <table class="w-full min-w-[760px] text-sm text-slate-700 dark:text-slate-200">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold">类型</th>
                    <th class="px-4 py-3 text-left font-semibold">文件名</th>
                    <th class="px-4 py-3 text-left font-semibold">客户</th>
                    <th class="px-4 py-3 text-left font-semibold">大小</th>
                    <th class="px-4 py-3 text-right font-semibold">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse ($custFiles as $file)
                    <tr class="transition hover:bg-slate-50 dark:hover:bg-slate-800/40">
                        <td class="px-4 py-3 align-middle">
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                                {{ $file->typeLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3 align-middle max-w-[320px] truncate font-medium text-slate-900 dark:text-white" title="{{ $file->file_name }}">{{ $file->file_name }}</td>
                        <td class="max-w-[220px] px-4 py-3 align-middle text-slate-500 dark:text-slate-400"><span class="block truncate" title="{{ $file->customer?->name ?? '—' }}">{{ $file->customer?->name ?? '—' }}</span></td>
                        <td class="px-4 py-3 align-middle text-slate-500 dark:text-slate-400 whitespace-nowrap">{{ round($file->file_size / 1024, 1) }} KB</td>
                        <td class="px-4 py-3 align-middle text-right whitespace-nowrap">
                            <a href="{{ $file->url() }}" target="_blank"
                               class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-brand-600 transition hover:bg-brand-50 dark:text-brand-400 dark:hover:bg-brand-900/30">查看 / 下载</a>
                            <button type="button" wire:click="deleteCustomerFile({{ $file->id }})" wire:confirm="确定删除「{{ $file->file_name }}」？"
                                    class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-900/20">删除</button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8">
                            <x-empty-state icon="folder-open">
                                没有匹配的客户证件文件。在「客户管理 → 编辑客户」中可上传营业执照、开票资料等。
                            </x-empty-state>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($custFiles->hasPages())
        <div class="mt-4">{{ $custFiles->links() }}</div>
    @endif
    @endif
</div>
