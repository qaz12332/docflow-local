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

    {{-- 云端备份令牌：从系统设置页迁入，行为与校验逻辑保持不变 --}}
    <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-300">云端备份令牌</h3>
                <p class="mt-1 max-w-2xl text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    令牌过期后可直接在此更换，无需改代码或重新部署。新令牌加密保存在数据卷
                    <code class="rounded bg-slate-100 px-1 dark:bg-slate-800">storage/app/backup-github-token.enc</code>，
                    页面仅显示脱敏尾号；未配置时自动回退到环境变量 <code class="rounded bg-slate-100 px-1 dark:bg-slate-800">BACKUP_GITHUB_TOKEN</code>。
                </p>
            </div>
            <div class="text-right">
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium {{ $github_token_masked !== '' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $github_token_masked !== '' ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                    {{ $github_token_masked !== '' ? '已配置' : '未配置（使用环境变量）' }}
                </span>
                @if ($github_token_masked !== '')
                    <p class="mt-1 font-mono text-xs text-slate-500 dark:text-slate-400">当前尾号 {{ $github_token_masked }}</p>
                @endif
                @if ($github_token_updated_at !== '')
                    <p class="mt-0.5 text-xs text-slate-400">更新于 {{ $github_token_updated_at }}</p>
                @endif
            </div>
        </div>

        <div class="mt-5 flex flex-wrap items-end gap-3">
            <div class="min-w-[260px] flex-1">
                <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">新的 GitHub 令牌</label>
                <input wire:model="github_token" type="password" autocomplete="new-password" placeholder="github_pat_..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 min-h-11 text-base text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                @error('github_token') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <flux:button wire:click="saveBackupToken" variant="primary" class="bg-brand-600 hover:bg-brand-700">
                保存令牌
            </flux:button>
            @if ($github_token_masked !== '')
                <flux:button wire:click="clearBackupToken" wire:confirm="确定清除云端令牌？清除后将回退使用环境变量中的令牌。" variant="danger">
                    清除令牌
                </flux:button>
            @endif
        </div>

        @if ($backup_token_saved)
            <div class="mt-4 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300">
                <flux:icon name="check-circle" class="h-5 w-5" />
                云端备份令牌已保存（加密存储，页面仅显示尾号），后续备份立即使用新令牌。
            </div>
        @endif

        <p class="mt-3 text-xs leading-relaxed text-slate-400">
            令牌以加密形式保存在 <code class="rounded bg-slate-100 px-1 dark:bg-slate-800">storage/app/backup-github-token.enc</code>（挂载卷内，容器重建不丢失），不会写入 .env，也不会进入备份包。未配置时沿用环境变量 BACKUP_GITHUB_TOKEN。
        </p>
    </div>

    {{-- 统一还原入口：不依赖列表里是否已有全量包 --}}
    <div class="mb-6 rounded-2xl border border-rose-200 bg-white p-5 shadow-sm dark:border-rose-900/60 dark:bg-slate-800">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-base font-semibold text-slate-900 dark:text-white">从备份包还原</h3>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    支持 .tar.gz 全量包（含数据库、印章/Logo、客户资料、APP_KEY）与 .sqlite / .sqlite.gz 数据库备份。
                    上传后先校验文件内容，自动备份当前数据并生成回滚点，再覆盖恢复；即使列表里没有全量包也能从这里还原。
                </p>
            </div>
            <span class="rounded-md bg-rose-50 px-2 py-1 text-xs font-medium text-rose-700 dark:bg-rose-900/30 dark:text-rose-300">危险操作 · 可回滚</span>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <input type="file" wire:model="restoreUpload" accept=".tar.gz,.sqlite,.sqlite.gz"
                   class="block w-full max-w-md text-base text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200 dark:text-slate-300 dark:file:bg-slate-700 dark:file:text-slate-100">
            <button wire:click="uploadAndRestore"
                    wire:confirm="确定上传并还原？系统会先校验备份文件内容，随后自动备份当前数据并生成回滚点，再覆盖现有数据库（全量包还会覆盖印章、客户资料与 APP_KEY）。误操作可从回滚点恢复。"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center justify-center rounded-xl border border-rose-800 bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:border-rose-900 hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:border-slate-400 disabled:bg-slate-300 disabled:text-slate-700 disabled:shadow-none disabled:opacity-100 dark:focus:ring-offset-slate-800 dark:disabled:border-slate-600 dark:disabled:bg-slate-600 dark:disabled:text-slate-100">
                <span wire:loading.remove>上传并还原</span>
                <span wire:loading>还原中…</span>
            </button>
        </div>
        @error('restoreUpload')
            <p class="mt-2 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
        @enderror
        <p class="mt-2 text-xs text-slate-400 dark:text-slate-500">
            还原会先自动备份当前数据、可回滚；请务必在还原前确认备份包来源可信。
            上传的全量包若未附带 .sha256，会按上传字节生成伴随校验值（仅保证传输完整、不代表来源可信）；需要来源校验请先用命令行 verify 原包。
        </p>
    </div>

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
            <table class="w-full min-w-[720px] text-left text-sm">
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
                            <td class="max-w-[240px] px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-200"><span class="block truncate" title="{{ $b['file'] }}">{{ $b['file'] }}</span></td>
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
                                            wire:confirm="确定用此全量包还原？系统会先校验整包 SHA256 与文件清单，并自动备份当前数据、生成回滚点；随后覆盖当前数据库、印章/Logo、客户资料与 APP_KEY。误操作可从回滚点恢复。"
                                            wire:loading.attr="disabled"
                                            class="ml-3 inline-flex items-center justify-center rounded-lg border border-rose-800 bg-rose-700 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:border-rose-900 hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:border-slate-400 disabled:bg-slate-300 disabled:text-slate-700 disabled:shadow-none disabled:opacity-100 dark:focus:ring-offset-slate-800 dark:disabled:border-slate-600 dark:disabled:bg-slate-600 dark:disabled:text-slate-100">还原</button>
                                @else
                                    <button wire:click="restoreDatabase('{{ $b['file'] }}')"
                                            wire:confirm="确定用此数据库备份还原？系统会先校验 SQLite 文件并自动备份当前数据、生成回滚点，再覆盖当前数据库。误操作可从回滚点恢复。"
                                            wire:loading.attr="disabled"
                                            class="ml-3 inline-flex items-center justify-center rounded-lg border border-rose-800 bg-rose-700 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:border-rose-900 hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:border-slate-400 disabled:bg-slate-300 disabled:text-slate-700 disabled:shadow-none disabled:opacity-100 dark:focus:ring-offset-slate-800 dark:disabled:border-slate-600 dark:disabled:bg-slate-600 dark:disabled:text-slate-100">还原</button>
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
            每条备份右侧的「还原」与上方「上传并还原」都会先校验文件、自动备份当前数据并生成回滚点，可放心尝试。
        </div>
    </div>
</div>
