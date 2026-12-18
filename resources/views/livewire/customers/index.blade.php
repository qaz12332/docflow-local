<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">客户管理</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">客户档案 · 分类与分级 · 往来记录关联</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <button wire:click="exportCsv" wire:loading.attr="disabled"
                    class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                <span wire:loading.remove>⬇ 导出 CSV</span>
                <span wire:loading>导出中…</span>
            </button>
            <a href="{{ route('customers.create') }}"
               class="magnetic rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                + 新增客户
            </a>
        </div>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- 筛选 --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <input type="text" wire:model.live="search" placeholder="搜索名称 / 联系人 / 电话 / 编号"
               class="field-input w-72" wire:loading.class="opacity-60">
        <select wire:model.live="filterCategory" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="">全部分类</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat }}">{{ $cat }}</option>
            @endforeach
        </select>
    </div>

    {{-- v5.1.0 R3：手机端卡片式（上下滑），桌面 ≥768px 完整恢复表格；wire 绑定与文案零改 --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="overflow-x-auto">
            <table class="block w-full min-w-0 text-left text-sm md:table md:min-w-[720px]">
                <thead class="hidden bg-slate-50 text-xs uppercase tracking-wide text-slate-500 md:table-header-group dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">编号</th>
                        <th class="px-4 py-3">客户名称</th>
                        <th class="px-4 py-3">联系人</th>
                        <th class="px-4 py-3">电话</th>
                        <th class="px-4 py-3">分类</th>
                        <th class="px-4 py-3">分级</th>
                        <th class="px-4 py-3">信用额度</th>
                        <th class="px-4 py-3 text-center">文档数</th>
                        <th class="px-4 py-3">最近单据</th>
                        <th class="px-4 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="block divide-y divide-slate-100 md:table-row-group dark:divide-slate-700">
                    @forelse ($customers as $c)
                        <tr class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-0.5 border-b border-slate-100 px-3 py-2 hover:bg-slate-50 md:table-row md:border-0 md:p-0 dark:border-slate-700 dark:hover:bg-slate-700/30">
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-4 md:py-3 dark:text-slate-300">{{ $c->code ?? '—' }}</td>
                            <td class="order-1 min-w-0 flex-1 px-0 py-0 text-slate-800 md:order-none md:table-cell md:px-4 md:py-3 dark:text-slate-100">
                                <a href="{{ route('customers.show', $c->id) }}" class="block truncate font-semibold text-brand-700 hover:underline dark:text-brand-300" title="{{ $c->name }}">{{ $c->name }}</a>
                            </td>
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-4 md:py-3 dark:text-slate-300">{{ $c->contact_name ?? '—' }}</td>
                            <td class="order-2 shrink-0 px-0 py-0 text-xs text-slate-600 md:order-none md:table-cell md:px-4 md:py-3 md:text-sm dark:text-slate-300">{{ $c->phone ?? '—' }}</td>
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-4 md:py-3 dark:text-slate-300"><span class="long-name-cell" title="{{ $c->category ?? '—' }}">{{ $c->category ?? '—' }}</span></td>
                            <td class="hidden px-0 py-0 md:table-cell md:px-4 md:py-3">@if($c->level)<span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">{{ $c->level }}</span>@else — @endif</td>
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-4 md:py-3 dark:text-slate-300">{{ $c->credit_limit !== null ? '¥'.number_format($c->credit_limit,2) : '—' }}</td>
                            <td class="hidden px-0 py-0 md:table-cell md:px-4 md:py-3"><a href="{{ route('customers.show', $c->id) }}" class="text-slate-500 hover:text-brand-600 dark:text-slate-400">{{ $c->documents_count ?? 0 }}</a></td>
                            <td class="hidden px-0 py-0 md:table-cell md:px-4 md:py-3">@if($c->latestDocument)<a href="{{ route('documents.print', $c->latestDocument->id) }}" target="_blank" class="inline-flex items-center gap-1.5 text-slate-700 hover:text-brand-600 dark:text-slate-200"><span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">{{ $docTypes[$c->latestDocument->type]['label'] ?? $c->latestDocument->type }}</span><span class="font-mono text-xs">{{ $c->latestDocument->doc_no }}</span></a>@else<span class="text-slate-300">—</span>@endif</td>
                            <td class="order-3 min-w-0 px-0 py-0 text-xs text-slate-500 md:order-none md:table-cell md:px-4 md:py-3 md:text-sm dark:text-slate-400"><span class="md:hidden block truncate">{{ $c->code ?? '—' }}@if($c->contact_name) · {{ $c->contact_name }}@endif@if($c->category) · {{ $c->category }}@endif</span><span class="hidden md:inline">编辑 / 删除</span></td>
                            <td class="order-4 shrink-0 justify-self-end px-0 py-0 md:order-none md:table-cell md:px-4 md:py-3"><div class="flex justify-end gap-1"><a href="{{ route('customers.edit', $c->id) }}" aria-label="编辑客户" class="inline-flex h-8 w-8 items-center justify-center text-slate-500 hover:text-slate-700 md:h-auto md:w-auto dark:text-slate-400"><svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13.5 13.5 4l2.5 2.5L6.5 16H4v-2.5Z"/></svg></a><button wire:click="delete({{ $c->id }})" wire:confirm="确定删除该客户？" aria-label="删除客户" class="inline-flex h-8 w-8 items-center justify-center text-rose-500 hover:text-rose-600 md:h-auto md:w-auto"><svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 6h12M8 6V4h4v2M6 6l1 10h6l1-10"/></svg></button></div></td>
                        </tr>
                    @empty
                        <tr class="block md:table-row">
                            <td colspan="10" class="block md:table-cell">
                                <x-empty-state icon="user-group" :cta="['url' => route('customers.create'), 'label' => '+ 新增客户']">
                                    还没有客户档案。添加客户后，生成文件时可直接带出抬头与联系方式。
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">
            {{ $customers->links() }}
        </div>
    </div>
</div>
