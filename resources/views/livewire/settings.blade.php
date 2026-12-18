<div class="mx-auto max-w-6xl space-y-6 pb-24 md:pb-10">

    {{-- 页头：标题与保存入口 --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-slate-900 dark:text-white">系统设置 · 公司表头</h2>
                <p class="mt-2 max-w-3xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                    此处信息将作为所有生成商务文件的统一抬头（公司名、税号、开户行、联系方式等）。修改后点击右上角保存即可生效。
                </p>
            </div>
            <div class="mobile-action-bar fixed bottom-0 inset-x-0 z-40 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur md:static md:bg-transparent md:px-0 md:pb-0 md:pt-5 md:shadow-none md:backdrop-blur-none dark:border-slate-700 dark:bg-slate-900/95 md:dark:bg-transparent md:border-0 md:pt-0">
                <flux:button wire:click="save" variant="primary" class="bg-brand-600 hover:bg-brand-700">
                    <flux:icon name="check" class="h-4 w-4" />
                    保存更改
                </flux:button>
            </div>
        </div>
    </div>

    @if ($saved)
        <div class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200">
            <flux:icon name="check-circle" class="h-5 w-5 shrink-0" />
            公司信息已成功保存。
        </div>
    @endif

    {{-- 四个模块统一栅格与卡片外框：公司信息/印章整行，Logo/证照各占半行 --}}
    <div class="grid items-start gap-6 xl:grid-cols-2">

        {{-- 公司信息：整行全宽，三列栅格 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800 xl:col-span-2">
            <div class="mb-5 border-b border-slate-200 pb-4 dark:border-slate-700">
                <h3 class="text-base font-semibold text-slate-900 dark:text-white">公司基本信息</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">用于所有商务文件的信头与落款，请与营业执照信息保持一致。</p>
            </div>
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="field-label">公司全称 <span class="text-rose-600 dark:text-rose-400">*</span></label>
                    <input wire:model="company_name" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white"
                           placeholder="请输入营业执照上的公司全称">
                    @error('company_name') <p class="mt-1 text-xs font-medium text-rose-700 dark:text-rose-300">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="field-label">品牌名</label>
                    <input wire:model="brand_name" type="text" placeholder="选填，如公司英文简称"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="field-label">税号</label>
                    <input wire:model="tax_number" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="field-label">联系电话</label>
                    <input wire:model="phone" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>

                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="field-label">公司地址</label>
                    <input wire:model="address" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="field-label">传真</label>
                    <input wire:model="fax" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="field-label">邮箱</label>
                    <input wire:model="email" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="field-label">开户银行</label>
                    <input wire:model="bank_name" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>

                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="field-label">银行账号</label>
                    <input wire:model="bank_account" type="text"
                           class="field-input dark:bg-slate-900 dark:text-white">
                </div>
            </div>
        </section>

        {{-- Logo --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="mb-5 border-b border-slate-200 pb-4 dark:border-slate-700">
                <h3 class="text-base font-semibold text-slate-900 dark:text-white">LOGO</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">上传即替换，用于文件页眉与打印件。</p>
            </div>
            <div class="flex h-36 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 dark:border-slate-600 dark:bg-slate-900">
                @if ($logoAsset)
                    <img src="{{ $logoAsset->url() }}" alt="Logo" class="max-h-24 max-w-full object-contain">
                @elseif ($setting?->logo_path)
                    <img src="{{ asset('storage/' . $setting->logo_path) }}" alt="Logo" class="max-h-24 max-w-full object-contain">
                @else
                    <span class="text-sm font-medium text-slate-500 dark:text-slate-300">未设置</span>
                @endif
            </div>
            <div class="mt-4 flex flex-col gap-2">
                <input type="file" wire:model="logoUpload" accept=".jpg,.jpeg,.png,.webp"
                       class="block w-full text-base text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:font-medium file:text-brand-700 hover:file:bg-brand-100 dark:text-slate-300 dark:file:bg-brand-900/40 dark:file:text-brand-200">
                <flux:button wire:click="uploadLogo" variant="primary" size="sm" class="bg-brand-600 hover:bg-brand-700"
                             wire:loading.attr="disabled">上传 / 替换 Logo</flux:button>
                @error('assetUpload') <p class="text-xs font-medium text-rose-700 dark:text-rose-300">{{ $message }}</p> @enderror
                <div wire:loading wire:target="logoUpload" class="text-xs font-medium text-slate-600 dark:text-slate-300">正在上传…</div>
            </div>
        </section>

        {{-- 公司证照存放：上传、预览、删除合并为同一区块 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="mb-5 border-b border-slate-200 pb-4 dark:border-slate-700">
                <h3 class="text-base font-semibold text-slate-900 dark:text-white">公司证照存放</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">支持 jpg / png / webp / pdf，单文件 ≤10MB。证照仅作在线预览存档，不写入任何单据表头、不参与单据生成。</p>
            </div>

            {{-- 统一上传：先选类型，再选文件；下方每类另有快捷上传 --}}
            <div class="mb-5 rounded-xl border border-slate-200 bg-slate-50/60 p-4 dark:border-slate-700 dark:bg-slate-900/50">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="field-label">证照类型</label>
                        <select wire:model="assetKind" class="field-input dark:bg-slate-900 dark:text-white">
                            <option value="license_business">营业执照</option>
                            <option value="license_invoice">开票资料</option>
                            <option value="custom">自定义（自己命名）</option>
                        </select>
                    </div>
                    @if ($assetKind === 'custom')
                        <div>
                            <label class="field-label">类型名称 <span class="text-rose-600 dark:text-rose-400">*</span></label>
                            <input type="text" wire:model.defer="customKindLabel" maxlength="120"
                                   placeholder="如：环评证书 / 危化品许可证"
                                   class="field-input dark:bg-slate-900 dark:text-white">
                            @error('customKindLabel') <p class="mt-1 text-xs font-medium text-rose-700 dark:text-rose-300">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <div>
                        <label class="field-label">名称 / 备注（可选）</label>
                        <input type="text" wire:model.defer="assetLabel" placeholder="如：2026 年年检版"
                               class="field-input dark:bg-slate-900 dark:text-white">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="field-label">选择文件</label>
                        <input type="file" wire:model="assetUpload" accept=".jpg,.jpeg,.png,.webp,.pdf"
                               class="block w-full text-base text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-white file:px-3 file:py-1.5 file:font-medium file:text-slate-700 hover:file:bg-slate-100 dark:text-slate-300 dark:file:bg-slate-700 dark:file:text-slate-100">
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <flux:button wire:click="uploadAsset" variant="primary" size="sm" class="bg-brand-600 hover:bg-brand-700"
                                 wire:loading.attr="disabled">上传证照</flux:button>
                    <div wire:loading wire:target="assetUpload" class="text-xs font-medium text-slate-600 dark:text-slate-300">正在上传…</div>
                </div>
                @error('assetUpload') <p class="mt-2 text-xs font-medium text-rose-700 dark:text-rose-300">{{ $message }}</p> @enderror
                @error('assetKind') <p class="mt-2 text-xs font-medium text-rose-700 dark:text-rose-300">{{ $message }}</p> @enderror
            </div>

            @foreach ([
                '营业执照' => 'license_business',
                '开票资料' => 'license_invoice',
            ] as $licenseTitle => $licenseKind)
                <div class="mb-4 rounded-xl border border-slate-200 bg-slate-50/60 p-4 last:mb-0 dark:border-slate-700 dark:bg-slate-900/50">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $licenseTitle }}</span>
                        <span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $assetsByKind[$licenseKind]->count() }} 份</span>
                    </div>
                    <div class="space-y-2">
                        @forelse ($assetsByKind[$licenseKind] as $asset)
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                <a href="{{ $asset->url() }}" target="_blank" rel="noopener" class="inline-block max-w-[240px] truncate align-bottom font-medium text-brand-700 hover:underline dark:text-brand-300" title="{{ $asset->file_name }}">{{ $asset->label ?: $asset->file_name }}</a>
                                <a href="{{ $asset->url() }}" target="_blank" rel="noopener" class="act-pill act-pill-brand">预览</a>
                                <a href="{{ $asset->url() }}" download="{{ $asset->file_name }}" class="act-pill act-pill-neutral">下载</a>
                                <button type="button" wire:click="removeAsset({{ $asset->id }})" wire:confirm="确认删除该证照？历史单据不受影响。"
                                        class="act-pill act-pill-danger">删除</button>
                            </div>
                        @empty
                            <p class="text-sm text-slate-600 dark:text-slate-300">尚未上传，可在上方选类型上传，或用下方快捷上传。</p>
                        @endforelse
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <input type="file" wire:model="assetUpload" accept=".jpg,.jpeg,.png,.webp,.pdf"
                               class="block min-w-0 flex-1 text-base text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-white file:px-3 file:py-1.5 file:font-medium file:text-slate-700 hover:file:bg-slate-100 dark:text-slate-300 dark:file:bg-slate-700 dark:file:text-slate-100">
                        <flux:button wire:click="uploadAssetFor('{{ $licenseKind }}')" size="sm" class="shrink-0"
                                     wire:loading.attr="disabled">快捷上传{{ $licenseTitle }}</flux:button>
                    </div>
                    @error('assetUpload') <p class="mt-2 text-xs font-medium text-rose-700 dark:text-rose-300">{{ $message }}</p> @enderror
                </div>
            @endforeach

            {{-- 自定义证照：复用 label 显示用户命名，预览/下载/软删沿用既有路径 --}}
            <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 dark:border-slate-700 dark:bg-slate-900/50">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-100">自定义证照</span>
                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $assetsByKind['custom']->count() }} 份</span>
                </div>
                <div class="space-y-2">
                    @forelse ($assetsByKind['custom'] as $asset)
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <a href="{{ $asset->url() }}" target="_blank" rel="noopener" class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $asset->label ?: $asset->kindLabel() }}</a>
                            <a href="{{ $asset->url() }}" target="_blank" rel="noopener" class="act-pill act-pill-brand">预览</a>
                            <a href="{{ $asset->url() }}" download="{{ $asset->file_name }}" class="act-pill act-pill-neutral">下载</a>
                            <button type="button" wire:click="removeAsset({{ $asset->id }})" wire:confirm="确认删除该证照？历史单据不受影响。"
                                    class="act-pill act-pill-danger">删除</button>
                        </div>
                    @empty
                        <p class="text-sm text-slate-600 dark:text-slate-300">尚未上传，可在上方选择「自定义（自己命名）」并填写类型名称后上传。</p>
                    @endforelse
                </div>
            </div>
        </section>

        {{-- 印章：系统内置默认章预览 + 已上传多版本 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800 xl:col-span-2">
            <div class="mb-5 border-b border-slate-200 pb-4 dark:border-slate-700">
                <h3 class="text-base font-semibold text-slate-900 dark:text-white">印章（内置默认 + 每类可多枚）</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">下方同时展示系统内置默认章与已上传版本。设默认后，新单据「本次用章」默认选中该枚；未设上传默认章时沿用系统内置章。删除默认章后同类剩余首条自动顶上，软删保留文件，历史单据盖章不变。</p>
            </div>

            <div class="grid gap-5 md:grid-cols-3">
                @foreach ([
                    '业务专用章'  => 'seal_business',
                    '财务专用章'  => 'seal_finance',
                    '仓库专用章'  => 'seal_warehouse',
                ] as $sealTitle => $sealKind)
                    @php
                        $builtInSeal = $defaultSeals[$sealKind] ?? null;
                        $uploadedSeals = $assetsByKind[$sealKind];
                        $sealCount = $uploadedSeals->count() + ($builtInSeal ? 1 : 0);
                    @endphp
                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 dark:border-slate-700 dark:bg-slate-900/50">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $sealTitle }}</span>
                            <span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">@if ($builtInSeal)共 {{ $sealCount }} 枚（含系统默认）@else{{ $uploadedSeals->count() }} 枚@endif</span>
                        </div>

                        {{-- 系统内置默认章：文件真实存在才渲染图片，缺失时优雅降级 --}}
                        @if ($builtInSeal)
                            <div class="mb-3 flex items-start gap-3 rounded-lg border border-brand-200 bg-white p-3 dark:border-brand-800 dark:bg-slate-800">
                                <a href="{{ $builtInSeal['url'] }}" target="_blank" rel="noopener" class="shrink-0">
                                    <img src="{{ $builtInSeal['url'] }}" alt="{{ $sealTitle }}系统默认章" class="aspect-square w-12 rounded border border-slate-200 bg-white object-contain dark:border-slate-600">
                                </a>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-semibold text-slate-800 dark:text-slate-100">系统默认章</span>
                                        <span class="inline-block max-w-[240px] truncate rounded-md bg-slate-100 px-2 py-0.5 align-bottom text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300" title="{{ $builtInSeal['file_name'] }}">{{ $builtInSeal['file_name'] }}</span>
                                    </div>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">未设置上传默认章时，新单据沿用此章。</p>
                                </div>
                            </div>
                        @else
                            <div class="mb-3 rounded-lg border border-dashed border-slate-300 bg-white px-3 py-2 text-xs leading-relaxed text-slate-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                系统默认章文件缺失（客户现场随包提供），不影响已上传印章使用。
                            </div>
                        @endif

                        <div class="space-y-2">
                            @forelse ($uploadedSeals as $asset)
                                <div class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-800">
                                    <div class="flex items-start gap-3">
                                        <a href="{{ $asset->url() }}" target="_blank" rel="noopener" class="shrink-0">
                                            <img src="{{ $asset->url() }}" alt="{{ $sealTitle }}" class="h-12 w-12 rounded border border-slate-200 object-contain dark:border-slate-600">
                                        </a>
                                        <div class="min-w-0 flex-1">
                                            <input type="text" wire:model.defer="editAssetLabel.{{ $asset->id }}"
                                                   placeholder="{{ $asset->label ?: $asset->file_name }}"
                                                   class="field-input dark:bg-slate-900 dark:text-white !py-1.5 text-base">
                                            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                                @if ($asset->is_default)
                                                    <span class="rounded-md bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200">默认</span>
                                                @else
                                                    <button type="button" wire:click="setDefaultAsset({{ $asset->id }})" class="act-pill act-pill-brand">设默认</button>
                                                @endif
                                                <button type="button" wire:click="saveAssetLabel({{ $asset->id }})" class="act-pill act-pill-neutral">改名</button>
                                                <button type="button" wire:click="removeAsset({{ $asset->id }})" wire:confirm="确认删除该印章？已盖章的历史单据不受影响。"
                                                        class="act-pill act-pill-danger">删除</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm text-slate-600 dark:text-slate-300">尚未上传自定义章，打印时沿用上方系统默认章。</p>
                            @endforelse
                        </div>
                        <div class="mt-3 flex flex-col gap-2">
                            <input type="file" wire:model="assetUpload" accept=".jpg,.jpeg,.png,.webp"
                                   class="block w-full text-base text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-white file:px-3 file:py-1.5 file:font-medium file:text-slate-700 hover:file:bg-slate-100 dark:text-slate-300 dark:file:bg-slate-700 dark:file:text-slate-100">
                            <input type="text" wire:model.defer="assetLabel" placeholder="备注名（如：带编号版）"
                                   class="field-input dark:bg-slate-900 dark:text-white">
                            <flux:button wire:click="uploadAssetFor('{{ $sealKind }}')" variant="primary" size="sm" class="w-full bg-brand-600 hover:bg-brand-700"
                                         wire:loading.attr="disabled">上传{{ $sealTitle }}</flux:button>
                        </div>
                        @error('assetUpload') <p class="mt-2 text-xs font-medium text-rose-700 dark:text-rose-300">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </section>

        {{-- v5.6.0 邮件设置（发件邮箱 / SMTP）：可随时替换服务器 / 账号 / 授权码 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800 xl:col-span-2">
            <div class="mb-5 border-b border-slate-200 pb-4 dark:border-slate-700">
                <h3 class="text-base font-semibold text-slate-900 dark:text-white">邮件设置（发件邮箱 / SMTP）</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                    用于发送单据邮件。可随时替换服务器、账号、密码/授权码；密码加密保存，留空表示不修改。未配置时沿用 .env 的 MAIL_* 配置。
                </p>
                @if ($mail_configured)
                    <p class="mt-1 text-xs font-medium text-emerald-600 dark:text-emerald-400">当前：已配置发件邮箱（{{ $mail_from_address !== '' ? $mail_from_address : $mail_username }}）</p>
                @else
                    <p class="mt-1 text-xs font-medium text-amber-600 dark:text-amber-400">当前：尚未配置发件邮箱（单据邮件不会真正发出）</p>
                @endif
            </div>

            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="field-label">SMTP 服务器 <span class="text-rose-600 dark:text-rose-400">*</span></label>
                    <input wire:model="mail_host" type="text" class="field-input" placeholder="如 smtp.qq.com / smtp.163.com">
                    @error('mail_host') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">端口 <span class="text-rose-600 dark:text-rose-400">*</span></label>
                    <input wire:model="mail_port" type="number" min="1" max="65535" class="field-input" placeholder="465 或 587">
                    @error('mail_port') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">加密方式</label>
                    <select wire:model="mail_encryption" class="field-input max-w-full truncate">
                        <option value="ssl">SSL（常用端口 465）</option>
                        <option value="tls">STARTTLS（常用端口 587）</option>
                        <option value="none">不加密（常用端口 25）</option>
                    </select>
                    @error('mail_encryption') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">账号</label>
                    <input wire:model="mail_username" type="text" class="field-input" placeholder="完整邮箱地址，如 123456@qq.com">
                </div>
                <div>
                    <label class="field-label">密码 / 授权码</label>
                    <input wire:model="mail_password" type="password" class="field-input" autocomplete="new-password"
                           placeholder="{{ $mail_configured ? '已保存（留空不修改），输入则替换' : '邮箱授权码（不是邮箱登录密码）' }}">
                    @error('mail_password') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">发件人邮箱 <span class="text-xs font-normal text-slate-400">留空默认 = 账号</span></label>
                    <input wire:model="mail_from_address" type="email" class="field-input" placeholder="如 noreply@你的公司.com">
                    @error('mail_from_address') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">发件人名称 <span class="text-xs font-normal text-slate-400">留空默认 = 公司名</span></label>
                    <input wire:model="mail_from_name" type="text" class="field-input" placeholder="如 销售部 / 客服">
                </div>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                <button type="button" wire:click="saveMailSettings" wire:loading.attr="disabled"
                        class="magnetic inline-flex min-h-11 items-center rounded-xl bg-brand-600 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60">
                    <span wire:loading.remove wire:target="saveMailSettings">保存邮件设置</span>
                    <span wire:loading wire:target="saveMailSettings">保存中…</span>
                </button>
                <span class="text-xs text-slate-400">常见：QQ 邮箱 smtp.qq.com:465 SSL；163 邮箱 smtp.163.com:465 SSL；腾讯企业邮 smtp.exmail.qq.com:465 SSL；密码处填「授权码」。</span>
            </div>

            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900/40">
                <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">测试发送</div>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">用当前填写的 SMTP 配置发一封测试邮件（无需先保存），验证是否能正常发信。</p>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <input wire:model="mail_test_to" type="email" class="field-input max-w-xs" placeholder="测试收件人邮箱">
                    <button type="button" wire:click="sendTestMail" wire:loading.attr="disabled"
                            class="act-pill act-pill-brand min-h-11 px-4 text-sm">
                        <span wire:loading.remove wire:target="sendTestMail">发送测试邮件</span>
                        <span wire:loading wire:target="sendTestMail">发送中…</span>
                    </button>
                </div>
                @error('mail_test_to') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                @if ($mail_test_result)
                    <p class="mt-2 text-sm font-medium {{ $mail_test_ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">{{ $mail_test_result }}</p>
                @endif
            </div>

            {{-- v5.7.0 邮件正文模板：按单据类型分别措辞，可自定义覆盖；主题/正文默认用产品名称，不含金额 --}}
            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900/40">
                <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">邮件正文模板</div>
                <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    按单据类型配置默认主题与正文，打开「发邮件」页时会自动带入，仍可当场修改。可用占位符：
                    <span class="font-mono text-slate-600 dark:text-slate-300">{公司名} {客户名} {单据类型} {单据号} {单据标题} {单据日期} {产品名称} {电话} {邮箱} {地址} {日期}</span>
                    （按隐私要求默认不包含金额，摘要用产品名称代替）。
                </p>
                <div class="mt-3 grid gap-4">
                    <div>
                        <label class="field-label" for="template_type">单据类型</label>
                        <select id="template_type" wire:model.live="template_type" class="field-input max-w-xs">
                            @foreach (\App\Support\MailTemplate::types() as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="field-label" for="template_subject">邮件主题模板</label>
                        <input id="template_subject" wire:model="template_subject" type="text"
                               class="field-input w-full @error('template_subject') border-rose-400 @enderror">
                        @error('template_subject') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label" for="template_body">邮件正文模板</label>
                        <textarea id="template_body" wire:model="template_body" rows="10"
                                  class="field-input w-full resize-y font-mono leading-relaxed @error('template_body') border-rose-400 @enderror"></textarea>
                        @error('template_body') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <button type="button" wire:click="saveMailTemplate" wire:loading.attr="disabled"
                            class="magnetic inline-flex min-h-11 items-center rounded-xl bg-brand-600 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60">
                        <span wire:loading.remove wire:target="saveMailTemplate">保存模板</span>
                        <span wire:loading wire:target="saveMailTemplate">保存中…</span>
                    </button>
                    <button type="button" wire:click="resetMailTemplate" wire:confirm="恢复该单据类型的系统默认模板？"
                            class="act-pill act-pill-neutral min-h-11 px-4 text-sm">恢复默认模板</button>
                    @if ($template_message)
                        <span class="text-sm font-medium text-emerald-600 dark:text-emerald-400">{{ $template_message }}</span>
                    @endif
                </div>
            </div>
        </section>
    </div>

</div>
