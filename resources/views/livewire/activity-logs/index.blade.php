<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">操作日志</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">系统操作审计 · 永久保留</p>
        </div>
        <button wire:click="exportCsv" wire:loading.attr="disabled"
                class="magnetic rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
            <span wire:loading.remove>⬇ 导出 CSV</span>
            <span wire:loading>导出中…</span>
        </button>
    </div>

    {{-- 筛选 --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <select wire:model.live="filterUser" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="" @selected($filterUser === '')>全部操作者</option>
            @foreach ($users as $u)
                <option value="{{ $u->id }}" @selected($filterUser === (string) $u->id)>{{ $u->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="filterAction" class="field-input w-auto py-1.5" wire:loading.class="opacity-60">
            <option value="" @selected($filterAction === '')>全部动作</option>
            @foreach ($actions as $actionKey => $actionLabel)
                <option value="{{ $actionKey }}" @selected($filterAction === $actionKey)>{{ $actionLabel }}</option>
            @endforeach
        </select>
        <input type="date" wire:model.live="dateFrom" class="field-input w-auto" wire:loading.class="opacity-60" title="开始日期">
        <span class="text-xs text-slate-400">至</span>
        <input type="date" wire:model.live="dateTo" class="field-input w-auto" wire:loading.class="opacity-60" title="结束日期">
        <input type="text" wire:model.live="search" placeholder="搜索对象 / 描述"
               class="field-input w-64" wire:loading.class="opacity-60">
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">时间</th>
                        <th class="px-4 py-3">操作者</th>
                        <th class="px-4 py-3">动作</th>
                        <th class="px-4 py-3">对象</th>
                        <th class="px-4 py-3">描述</th>
                        <th class="px-4 py-3">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($logs as $log)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-300">
                                {{ $log->created_at?->format('Y-m-d H:i:s') ?? '—' }}
                            </td>
                            <td class="max-w-[160px] px-4 py-3 text-slate-800 dark:text-slate-100"><span class="block truncate" title="{{ $log->user_name ?? '—' }}">{{ $log->user_name ?? '—' }}</span></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700 dark:bg-slate-700 dark:text-slate-200">{{ $log->action_label }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200">
                                @if ($log->subject_type || $log->subject_label)
                                    <span class="text-xs text-slate-400 dark:text-slate-500">{{ $log->subject_type ?? '' }}</span>
                                    <span class="ml-1">{{ $log->subject_label ?? '—' }}</span>
                                @else
                                    <span class="text-slate-300 dark:text-slate-600">—</span>
                                @endif
                            </td>
                            <td class="max-w-[240px] px-4 py-3 text-slate-600 dark:text-slate-300"><span class="block truncate" title="{{ $log->description ?? '—' }}">{{ $log->description ?? '—' }}</span></td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-400 dark:text-slate-500">{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-empty-state icon="document-text">
                                    暂无操作日志。
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">
            {{ $logs->links() }}
        </div>
    </div>
</div>
