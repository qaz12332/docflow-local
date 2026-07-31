<div>
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-slate-900 dark:text-white">文件资源</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">生成文档 + 客户证件文件，按类型 / 编号 / 标题检索</p>
    </div>

    {{-- 检索 --}}
    <div class="mb-5 flex flex-wrap items-center gap-3">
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

    {{-- ── 生成文档卡片 ── --}}
    @if($filterSource == '' || $filterSource == 'document')
    <h3 class="mb-3 text-sm font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wide">生成文档（{{ $docs instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $docs->total() : count($docs->items ?? []) }}）</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 mb-8">
        @forelse ($docs as $doc)
            @php
                $meta = $allTypes[$doc->type] ?? [];
                $customer = $doc->data['customer_name'] ?? ($doc->data['party_a_name'] ?? ($doc->data['supplier_name'] ?? '—'));
            @endphp
            <div class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-brand-400 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
                        {{ $meta['label'] ?? $doc->type }}
                    </span>
                    <span class="text-xs text-slate-400">{{ $doc->issued_date ?? '—' }}</span>
                </div>
                <div class="mt-3 text-sm font-semibold text-slate-900 dark:text-white">{{ $doc->doc_no }}</div>
                <div class="mt-1 line-clamp-2 text-sm text-slate-600 dark:text-slate-300">{{ $doc->title }}</div>
                <div class="mt-1 text-xs text-slate-400">往来方：{{ $customer }}</div>

                <div class="mt-4 flex gap-3 border-t border-slate-100 pt-3 dark:border-slate-700">
                    <a href="{{ route('documents.print', $doc->id) }}" target="_blank"
                       class="text-sm font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">预览 / 打印</a>
                    <a href="{{ route('documents.email', $doc->id) }}"
                       class="text-sm font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">发邮件</a>
                    <a href="{{ route('documents.edit', $doc->id) }}"
                       class="text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                </div>
            </div>
        @empty
            @if($filterSource != 'customer_file')
            <div class="col-span-full">
                <x-empty-state icon="folder-open">
                    没有匹配的生成文档。去「文件生成」创建报价单、合同、送货单等业务单据吧。
                </x-empty-state>
            </div>
            @endif
        @endforelse
    </div>
    @if($docs instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $docs->hasPages())
        <div class="mb-8">{{ $docs->links() }}</div>
    @endif
    @endif

    {{-- ── 客户证件文件卡片 ── --}}
    @if($filterSource == '' || $filterSource == 'customer_file')
    <h3 class="mb-3 text-sm font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wide">客户证件文件（{{ $custFiles instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $custFiles->total() : count($custFiles->items ?? []) }}）</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($custFiles as $file)
            <div class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-amber-400 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                        {{ $file->typeLabel() }}
                    </span>
                    <span class="text-xs text-slate-400">{{ round($file->file_size / 1024, 1) }} KB</span>
                </div>
                <div class="mt-3 text-sm font-semibold text-slate-900 dark:text-white truncate" title="{{ $file->file_name }}">{{ $file->file_name }}</div>
                <div class="mt-1 text-xs text-slate-400">客户：{{ $file->customer->name ?? '—' }}</div>

                <div class="mt-4 flex gap-3 border-t border-slate-100 pt-3 dark:border-slate-700">
                    <a href="{{ $file->url() }}" target="_blank"
                       class="text-sm font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400">查看 / 下载</a>
                    <button type="button" wire:click="deleteCustomerFile({{ $file->id }})" wire:confirm="确定删除「{{ $file->file_name }}」？"
                            class="text-sm font-medium text-rose-400 hover:text-rose-600">删除</button>
                </div>
            </div>
        @empty
            @if($filterSource != 'document')
            <div class="col-span-full">
                <x-empty-state icon="folder-open">
                    没有匹配的客户证件文件。在「客户管理 → 编辑客户」中可上传营业执照、开票资料等。
                </x-empty-state>
            </div>
            @endif
        @endforelse
    </div>
    @if($custFiles instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $custFiles->hasPages())
        <div>{{ $custFiles->links() }}</div>
    @endif
    @endif
</div>
