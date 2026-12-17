<div>
    {{-- 页面标题 --}}
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-slate-900 dark:text-white">文件生成</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">统一表头 · 按类型自动匹配印章 · 一键打印 / 导出 PDF</p>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- 新建入口卡片 --}}
    <div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($enabledTypes as $type)
            <a href="{{ route('documents.create', $type['key']) }}"
               class="magnetic group flex items-start gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-brand-400 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-brand-600/10 text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
                    <flux:icon name="{{ $type['icon'] }}" class="h-6 w-6" />
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="text-base font-semibold text-slate-900 dark:text-white">{{ $type['label'] }}</span>
                        <flux:icon name="plus-circle" class="h-4 w-4 text-slate-300 group-hover:text-brand-500" />
                    </div>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ $type['description'] }}</p>
                </div>
            </a>
        @endforeach
    </div>

    {{-- 已生成文件列表 --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 dark:border-slate-700">
            <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">已生成文件（{{ $documents->count() }}）</h3>
            <select wire:model.live="filterType" class="field-input w-auto py-1.5 text-base">
                <option value="">全部类型</option>
                @foreach ($allTypes as $key => $t)
                    <option value="{{ $key }}">{{ $t['label'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">文件编号</th>
                        <th class="px-4 py-3">类型</th>
                        <th class="px-4 py-3">标题</th>
                        <th class="px-4 py-3">客户</th>
                        <th class="px-4 py-3">日期</th>
                        <th class="px-4 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($documents as $doc)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ $doc->doc_no ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $allTypes[$doc->type]['label'] ?? $doc->type }}</td>
                            <td class="max-w-[280px] px-4 py-3 text-slate-600 dark:text-slate-300"><span class="block truncate" title="{{ $doc->title }}">{{ $doc->title }}</span></td>
                            <td class="max-w-[200px] px-4 py-3 text-slate-600 dark:text-slate-300">
                                <span class="block truncate" title="{{ $doc->data['customer_name'] ?? ($doc->data['party_a_name'] ?? '—') }}">{{ $doc->data['customer_name'] ?? ($doc->data['party_a_name'] ?? '—') }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ $doc->issued_date ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-3">
                                    <a href="{{ route('documents.print', $doc->id) }}" target="_blank"
                                       class="text-brand-600 hover:text-brand-700 dark:text-brand-400">打印</a>
                                    <a href="{{ route('documents.edit', $doc->id) }}"
                                       class="text-slate-500 hover:text-slate-700 dark:text-slate-400">编辑</a>
                                    <button wire:click="delete({{ $doc->id }})" wire:confirm="确定删除该文件？"
                                            class="text-rose-500 hover:text-rose-600">删除</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-400">还没有生成任何文件，点击上方卡片开始。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
