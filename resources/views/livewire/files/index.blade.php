<div>
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-slate-900 dark:text-white">文件资源</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">按类型 / 编号 / 标题检索，一键预览打印</p>
    </div>

    {{-- 检索 --}}
    <div class="mb-5 flex flex-wrap items-center gap-3">
        <input type="text" wire:model.live="search" placeholder="搜索文件编号 / 标题"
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
        <button wire:click="exportCsv" wire:loading.attr="disabled"
                class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-1.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
            <span wire:loading.remove>⬇ 导出</span>
            <span wire:loading>导出中…</span>
        </button>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
                    <a href="{{ route('documents.edit', $doc->id) }}"
                       class="text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                </div>
            </div>
        @empty
            <div class="col-span-full">
                <x-empty-state icon="folder-open">
                    没有匹配的文件。去「文件生成」创建报价单、合同、送货单等业务单据吧。
                </x-empty-state>
            </div>
        @endforelse
    </div>

    <div class="mt-5">{{ $docs->links() }}</div>
</div>
