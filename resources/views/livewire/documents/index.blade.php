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

        {{-- v5.1.0 R3：手机端卡片式（上下滑），桌面 ≥768px 完整恢复表格；wire 绑定与文案零改 --}}
        <div class="overflow-x-auto">
            <table class="block w-full min-w-0 text-left text-sm md:table md:min-w-[720px]">
                <thead class="hidden bg-slate-50 text-xs uppercase tracking-wide text-slate-500 md:table-header-group dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">文件编号</th>
                        <th class="px-4 py-3">类型</th>
                        <th class="px-4 py-3">标题</th>
                        <th class="px-4 py-3">客户</th>
                        <th class="px-4 py-3">日期</th>
                        <th class="px-4 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="block divide-y divide-slate-100 md:table-row-group dark:divide-slate-700">
                    @forelse ($documents as $doc)
                        <tr class="flex flex-wrap items-center gap-x-2 gap-y-0.5 border-b border-slate-100 px-3 py-2.5 hover:bg-slate-50 md:table-row md:border-0 md:p-0 dark:border-slate-700 dark:hover:bg-slate-700/30">
                            <td class="order-1 min-w-0 flex-1 px-0 py-0 font-medium text-slate-800 md:order-none md:table-cell md:px-4 md:py-3 dark:text-slate-100"><span class="block truncate font-mono" title="{{ $doc->doc_no }}">{{ $doc->doc_no ?? '—' }}</span></td>
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-4 md:py-3 dark:text-slate-300">{{ $allTypes[$doc->type]['label'] ?? $doc->type }}</td>
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-4 md:py-3 dark:text-slate-300"><span class="block truncate" title="{{ $doc->title }}">{{ $doc->title }}</span></td>
                            <td class="hidden px-0 py-0 text-slate-600 md:table-cell md:px-4 md:py-3 dark:text-slate-300"><span class="block truncate" title="{{ $doc->data['customer_name'] ?? ($doc->data['party_a_name'] ?? '—') }}">{{ $doc->data['customer_name'] ?? ($doc->data['party_a_name'] ?? '—') }}</span></td>
                            <td class="hidden px-0 py-0 text-slate-500 md:table-cell md:px-4 md:py-3 dark:text-slate-400">{{ $doc->issued_date ?? '—' }}</td>
                            <td class="order-3 w-full px-0 py-0 text-xs text-slate-500 md:order-none md:table-cell md:w-auto md:px-4 md:py-3 md:text-sm dark:text-slate-400"><span class="md:hidden">{{ $allTypes[$doc->type]['label'] ?? $doc->type }} · {{ $doc->data['customer_name'] ?? ($doc->data['party_a_name'] ?? '—') }} · {{ $doc->issued_date ?? '—' }}</span></td>
                            <td class="order-2 shrink-0 px-0 py-0 text-xs text-brand-600 md:order-none md:table-cell md:px-4 md:py-3 md:text-sm dark:text-brand-400">打印</td>
                            <td class="order-4 shrink-0 px-0 py-0 md:order-none md:table-cell md:px-4 md:py-3"><div class="flex justify-end gap-1"><a href="{{ route('documents.print', $doc->id) }}" target="_blank" aria-label="打印单据" class="inline-flex h-8 w-8 items-center justify-center text-brand-600 hover:text-brand-700 md:h-auto md:w-auto dark:text-brand-400"><svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7V3h8v4M6 14H4V8h12v6h-2M6 11h8v6H6v-6Z"/></svg></a><a href="{{ route('documents.edit', $doc->id) }}" aria-label="编辑单据" class="inline-flex h-8 w-8 items-center justify-center text-slate-500 hover:text-slate-700 md:h-auto md:w-auto dark:text-slate-400"><svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13.5 13.5 4l2.5 2.5L6.5 16H4v-2.5Z"/></svg></a><button wire:click="delete({{ $doc->id }})" wire:confirm="确定删除该文件？" aria-label="删除单据" class="inline-flex h-8 w-8 items-center justify-center text-rose-500 hover:text-rose-600 md:h-auto md:w-auto"><svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 6h12M8 6V4h4v2M6 6l1 10h6l1-10"/></svg></button></div></td>
                        </tr>
                    @empty
                        <tr class="block md:table-row">
                            <td colspan="6" class="block px-4 py-10 text-center text-sm text-slate-400 md:table-cell">还没有生成任何文件，点击上方卡片开始。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
