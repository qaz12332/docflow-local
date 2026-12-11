<div class="mx-auto max-w-6xl space-y-6">

    <div class="mb-6 flex items-center justify-between">
        <div>
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">系统设置 · 公司表头</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">此处信息将作为所有生成商务文件的统一抬头（公司名、税号、开户行、联系方式等）。</p>
        </div>
        <flux:button wire:click="save" variant="primary" class="bg-brand-600 hover:bg-brand-700">
            <flux:icon name="check" class="h-4 w-4" />
            保存更改
        </flux:button>
    </div>

    @if ($saved)
        <div class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300">
            <flux:icon name="check-circle" class="h-5 w-5" />
            公司信息已成功保存。
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- 表单 --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900 lg:col-span-2">
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">公司全称 <span class="text-rose-500">*</span></label>
                    <input wire:model="company_name" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    @error('company_name') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">品牌名</label>
                    <input wire:model="brand_name" type="text" placeholder="U-Plating"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">税号</label>
                    <input wire:model="tax_number" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">公司地址</label>
                    <input wire:model="address" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">联系电话</label>
                    <input wire:model="phone" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">传真</label>
                    <input wire:model="fax" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">邮箱</label>
                    <input wire:model="email" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">开户银行</label>
                    <input wire:model="bank_name" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">银行账号</label>
                    <input wire:model="bank_account" type="text"
                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            </div>
        </div>

        {{-- 品牌资产预览 --}}
        <div class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-300">LOGO 预览</h3>
                <div class="flex h-32 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 dark:border-slate-700 dark:bg-slate-950">
                    @if ($setting?->logo_path)
                        <img src="{{ asset('storage/' . $setting->logo_path) }}" alt="Logo" class="max-h-24 max-w-full object-contain">
                    @else
                        <span class="text-sm text-slate-400">未设置</span>
                    @endif
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-300">印章预览</h3>
                <div class="grid grid-cols-3 gap-3">
                    @php
                        // seals 可能为 null（新建公司行/字段被清空），先兜底成数组再索引，避免 null['finance'] 致命
                        $seals = $setting?->seals ?? [];
                        $sealMap = [
                            'finance'   => ['label' => '财务章', 'path' => $seals['finance'] ?? null],
                            'warehouse' => ['label' => '仓库章', 'path' => $seals['warehouse'] ?? null],
                            'business'  => ['label' => '业务章', 'path' => $seals['business'] ?? null],
                        ];
                    @endphp
                    @foreach ($sealMap as $seal)
                        <div class="flex flex-col items-center gap-2">
                            <div class="flex h-20 w-20 items-center justify-center rounded-xl border border-slate-200 bg-white dark:border-slate-700">
                                @if ($seal['path'])
                                    <img src="{{ asset('storage/' . $seal['path']) }}" alt="{{ $seal['label'] }}" class="max-h-18 max-w-full object-contain">
                                @else
                                    <span class="text-xs text-slate-300">—</span>
                                @endif
                            </div>
                            <span class="text-xs text-slate-500 dark:text-slate-400">{{ $seal['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="mt-4 text-xs leading-relaxed text-slate-400">
                    印章为系统内置资产，将按规则自动加盖于对应文件（如合同/报价单用业务章，对账单用财务章，送货单用仓库章）。
                </p>
            </div>
        </div>
    </div>

    {{-- 数据备份 --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-300">数据备份</h3>
                <p class="mt-1 max-w-2xl text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    所有业务数据（客户、订单、文档、记账、产品库）都保存在本地数据库文件
                    <code class="rounded bg-slate-100 px-1 dark:bg-slate-800">storage/database/database.sqlite</code>。
                    建议定期备份，防止误删或磁盘损坏导致数据丢失。
                </p>
            </div>
            <flux:button wire:click="createBackup" variant="primary" class="bg-brand-600 hover:bg-brand-700">
                立即备份
            </flux:button>
        </div>

        @if ($backupDone)
            <div class="mt-4 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300">
                <flux:icon name="check-circle" class="h-5 w-5" />
                备份已创建并保存在本机 storage/backups 目录。
            </div>
        @endif

        <div class="mt-5">
            @if (count($backups) === 0)
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center text-sm text-slate-400 dark:border-slate-700 dark:bg-slate-950">
                    还没有备份，点击「立即备份」创建第一份。
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-xs uppercase tracking-wider text-slate-400 dark:border-slate-700">
                                <th class="px-3 py-2">备份时间</th>
                                <th class="px-3 py-2">大小</th>
                                <th class="px-3 py-2 text-right">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($backups as $b)
                                <tr class="border-b border-slate-100 dark:border-slate-800">
                                    <td class="px-3 py-2 text-slate-700 dark:text-slate-300">{{ date('Y-m-d H:i:s', $b['time']) }}</td>
                                    <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ number_format($b['size'] / 1024, 1) }} KB</td>
                                    <td class="px-3 py-2 text-right">
                                        <div class="inline-flex gap-3">
                                            <button wire:click="restoreBackup('{{ $b['file'] }}')" wire:confirm="确定用此备份还原？当前数据会先自动备份以防误操作。" class="text-emerald-600 hover:underline">还原</button>
                                            <button wire:click="downloadBackup('{{ $b['file'] }}')" class="text-brand-600 hover:underline">下载</button>
                                            <button wire:click="deleteBackup('{{ $b['file'] }}')" wire:confirm="确定删除此备份？" class="text-rose-500 hover:underline">删除</button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-xs leading-relaxed text-slate-400">
                    自动保留最近 20 份。也可直接点上表的「还原」一键恢复，不必手动覆盖文件。
                </p>
            @endif

            @if ($restored)
                <div class="mt-4 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300">
                    <flux:icon name="check-circle" class="h-5 w-5" />
                    已还原。请重启服务（双击 start.command，或重启 php artisan serve）使全部数据生效。
                </div>
            @endif

            {{-- 上传外部备份还原 --}}
            <div class="mt-6 border-t border-slate-100 pt-5 dark:border-slate-800">
                <h4 class="text-sm font-semibold text-slate-700 dark:text-slate-300">从外部备份文件还原</h4>
                <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    若你从其他电脑或旧备份拷贝来一个 <code class="rounded bg-slate-100 px-1 dark:bg-slate-800">.sqlite</code> 文件，可在此上传还原（还原前当前数据会自动备份，可回退）。
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <input type="file" wire:model="restoreUpload" accept=".sqlite"
                           class="block w-full max-w-xs text-sm text-slate-500 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-700 hover:file:bg-brand-100 dark:file:bg-brand-900/30 dark:file:text-brand-300">
                    <button wire:click="uploadBackup" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700">
                        上传并还原
                    </button>
                </div>
                @error('restoreBackup') <p class="mt-2 text-xs text-rose-500">{{ $message }}</p> @enderror
                @error('restoreUpload') <p class="mt-2 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
        </div>
    </div>

    {{-- 云端备份令牌 --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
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
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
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

</div>
