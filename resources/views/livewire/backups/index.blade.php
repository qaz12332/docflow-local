<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">备份管理</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">本地一致性快照 · 自包含全量包 · 可选推 GitHub 保险箱</p>
        </div>
        <button wire:click="runNow" wire:loading.attr="disabled"
                class="magnetic rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
            <span wire:loading.remove>⚡ 立即备份</span>
            <span wire:loading>备份中…（约数秒）</span>
        </button>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- 最近状态 --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">最近成功</div>
            @if ($status['last_success'])
                <div class="mt-2 text-sm font-medium text-emerald-600 dark:text-emerald-400">
                    {{ $status['last_success']->created_at?->format('Y-m-d H:i:s') ?? '—' }}
                </div>
                <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $status['last_success']->description ?? '' }}</div>
            @else
                <div class="mt-2 text-sm text-slate-400 dark:text-slate-500">尚无成功备份记录</div>
            @endif
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">最近失败</div>
            @if ($status['last_failure'])
                <div class="mt-2 text-sm font-medium text-rose-600 dark:text-rose-400">
                    {{ $status['last_failure']->created_at?->format('Y-m-d H:i:s') ?? '—' }}
                </div>
                <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $status['last_failure']->description ?? '' }}</div>
            @else
                <div class="mt-2 text-sm text-slate-400 dark:text-slate-500">暂无失败记录</div>
            @endif
        </div>
    </div>

    {{-- 本地备份列表 --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-200">
            本地备份（数据库保留最近 {{ config('backup.keep_local', 20) }} 份 · 全量包保留最近 {{ config('backup.keep_full_local', 20) }} 份）
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">文件名</th>
                        <th class="px-4 py-3">类型</th>
                        <th class="px-4 py-3">大小</th>
                        <th class="px-4 py-3">备份时间</th>
                        <th class="px-4 py-3 text-right">操作</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($local as $b)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <td class="px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-200">{{ $b['file'] }}</td>
                            <td class="px-4 py-3">
                                @if (($b['type'] ?? 'database') === 'full')
                                    <span class="rounded-md bg-brand-50 px-2 py-1 text-xs font-medium text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">全量包</span>
                                @else
                                    <span class="rounded-md bg-slate-100 px-2 py-1 text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300">数据库</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ number_format($b['size'] / 1024, 1) }} KB</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ date('Y-m-d H:i:s', $b['time']) }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button wire:click="downloadBackup('{{ $b['file'] }}')"
                                        class="text-slate-500 hover:text-brand-600 dark:text-slate-400">下载</button>
                                @if (($b['type'] ?? 'database') === 'full')
                                    <button wire:click="downloadChecksum('{{ $b['file'] }}.sha256')"
                                            class="ml-3 text-slate-500 hover:text-brand-600 dark:text-slate-400">校验值</button>
                                    <button wire:click="restoreFull('{{ $b['file'] }}')"
                                            wire:confirm="确定用此全量包还原？系统会先校验整包 SHA256 与文件清单，并自动生成回滚点；随后覆盖当前数据库、印章/Logo、客户资料与 APP_KEY。此操作不可撤销（可从回滚点恢复）。"
                                            wire:loading.attr="disabled"
                                            class="ml-3 text-rose-600 hover:text-rose-700 dark:text-rose-400">还原</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-empty-state icon="archive-box">
                                    还没有本地备份。点击右上角「立即备份」创建第一份。
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (! $hasFull)
            <div class="border-t border-slate-100 px-5 py-3 text-xs text-amber-600 dark:border-slate-700 dark:text-amber-400">
                暂无全量备份包，请先点击立即备份。
            </div>
        @endif
        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400">
            全量包含数据库、印章/Logo、客户资料、APP_KEY 与配置清单；点「还原」会先校验整包 SHA256 与文件清单，并自动生成回滚点。
            也可先下载 .sha256 自行校验，或用命令行预览：
            <code class="font-mono">php artisan app:backup:restore 备份包.tar.gz --dry-run</code>。
            云端失败时页面会显示「令牌失效」等明确提示，本地备份仍然有效。
        </div>
    </div>
</div>
