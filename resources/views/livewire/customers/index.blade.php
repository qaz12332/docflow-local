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

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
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
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($customers as $c)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ $c->code ?? '—' }}</td>
                            <td class="min-w-0 max-w-[200px] px-4 py-3 text-slate-800 dark:text-slate-100">
                                <a href="{{ route('customers.show', $c->id) }}" class="block truncate font-semibold text-brand-700 hover:underline dark:text-brand-300" title="{{ $c->name }}">{{ $c->name }}</a>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $c->contact_name ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $c->phone ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300"><span class="long-name-cell" title="{{ $c->category ?? '—' }}">{{ $c->category ?? '—' }}</span></td>
                            <td class="px-4 py-3">
                                @if($c->level)
                                    <span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">{{ $c->level }}</span>
                                @else — @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $c->credit_limit !== null ? '¥'.number_format($c->credit_limit,2) : '—' }}</td>
                            <td class="px-4 py-3 text-center">
                                <a href="{{ route('customers.show', $c->id) }}" class="text-slate-500 hover:text-brand-600 dark:text-slate-400">{{ $c->documents_count ?? 0 }}</a>
                            </td>
                            <td class="px-4 py-3">
                                @if($c->latestDocument)
                                    <a href="{{ route('documents.print', $c->latestDocument->id) }}" target="_blank"
                                       class="inline-flex items-center gap-1.5 text-slate-700 hover:text-brand-600 dark:text-slate-200">
                                        <span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">{{ $docTypes[$c->latestDocument->type]['label'] ?? $c->latestDocument->type }}</span>
                                        <span class="font-mono text-xs">{{ $c->latestDocument->doc_no }}</span>
                                    </a>
                                @else
                                    <span class="text-slate-300 dark:text-slate-600">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-3">
                                    <a href="{{ route('customers.edit', $c->id) }}" class="text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                                    <button wire:click="delete({{ $c->id }})" wire:confirm="确定删除该客户？"
                                            class="text-rose-500 hover:text-rose-600">删除</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10">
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
