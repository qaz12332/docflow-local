<div>
    {{-- 头部 --}}
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-3 text-sm text-slate-400">
                <a href="{{ $backLinks['primary']['url'] }}" class="hover:text-brand-500">{{ $backLinks['primary']['label'] }}</a>
                @if (! empty($backLinks['secondary']))
                    <a href="{{ $backLinks['secondary']['url'] }}" class="hover:text-brand-500">{{ $backLinks['secondary']['label'] }}</a>
                @endif
            </div>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $meta['label'] ?? '新建文件' }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $docNo ? '文件编号：'.$docNo : '保存后自动生成编号' }}</p>
        </div>
    </div>

    @if (session('notify'))
        {{-- v5.10.0：保存后停在详情页 / 结款失败等提示在本页也展示 --}}
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify') }}
        </div>
    @endif

    {{-- v5.10.0：流程步骤条（仅已保存单据；采购等非销售流程为空数组） --}}
    @if ($docId && ! empty($flowSteps))
        <x-flow-steps :steps="$flowSteps" />
    @endif

    <form wire:submit.prevent="save" class="space-y-6 pb-24 md:pb-0">
        {{-- 历史/已下线的单据类型在配置表里可能查不到（config() 返回 null → @include(null) 会 500）。
             这里降级为提示，保证旧数据的编辑页仍可打开，公共字段与打印设置照常可改。 --}}
        {{-- 注意：本文件必须保持「零 php 指令」。Blade 的 storePhpBlocks 正则是非贪婪配对的，
             一旦文件里同时存在行内 php 指令与 php...endphp 块，前者会与后者的结束标记配成一对、
             把中间几十行整段吞成原始 PHP（整页 Undefined variable 崩溃）。
             故此处用 if 条件内赋值取 form_view；页眉勾选项等计算一律走组件方法（见 headerFields()）。 --}}
        @if (($formView = config("document_types.types.{$type}.form_view")) && view()->exists($formView))
            @include($formView)
        @else
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800 dark:border-amber-700/50 dark:bg-amber-900/20 dark:text-amber-200">
                该文件类型（{{ $type ?? '未知' }}）已不在当前类型配置中，无法显示其专属表单。
                下方的打印设置与基础信息仍可编辑保存，如需完整编辑请联系管理员恢复该类型配置。
            </section>
        @endif

        {{-- 本次用章（R3）：默认选中该类默认章，可改选其他版本或「不加章」；保存时固化为快照 --}}
        @if ($sealEnabled)
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">本次用章</h3>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label">盖章选择</label>
                        <select class="field-input max-w-full truncate" wire:model="sealChoice">
                            <option value="auto">系统默认（自动盖章）</option>
                            @foreach ($sealOptions as $sealId => $sealLabel)
                                <option value="id:{{ $sealId }}">{{ $sealLabel }}</option>
                            @endforeach
                            <option value="none">不加章</option>
                        </select>
                        <p class="field-help mt-1">选定结果会随本单据保存为快照；之后设置页改默认章或删章，都不会改变这张单据的盖章。</p>
                    </div>
                    <div class="flex items-end">
                        <p class="text-xs leading-relaxed text-slate-400">
                            未上传印章时沿用系统内置印章；如需新增版本，请到「系统设置 · 印章（多版本）」上传并设为默认。
                        </p>
                    </div>
                </div>
            </section>
        @endif

        {{-- 打印微调：纸张 / 页眉 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">打印设置（纸张 / 页眉微调）</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label">纸张尺寸</label>
                    <select class="field-input max-w-full truncate" wire:model="printSettings.paper_size">
                        <option value="A4" @selected(($printSettings['paper_size'] ?? 'A4') === 'A4')>A4（210×297mm）</option>
                        <option value="A5" @selected(($printSettings['paper_size'] ?? 'A4') === 'A5')>A5（148×210mm）</option>
                        <option value="LETTER" @selected(($printSettings['paper_size'] ?? 'A4') === 'LETTER')>Letter（216×279mm）</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">页边距</label>
                    <select class="field-input max-w-full truncate" wire:model="printSettings.margin">
                        <option value="standard" @selected(($printSettings['margin'] ?? 'standard') === 'standard')>标准（14mm）</option>
                        <option value="narrow" @selected(($printSettings['margin'] ?? 'standard') === 'narrow')>窄（10mm）</option>
                        <option value="wide" @selected(($printSettings['margin'] ?? 'standard') === 'wide')>宽（18mm）</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">页眉样式</label>
                    <select class="field-input max-w-full truncate" wire:model="printSettings.header_style">
                        <option value="standard" @selected(($printSettings['header_style'] ?? 'standard') === 'standard')>标准（显示公司信头）</option>
                        <option value="none" @selected(($printSettings['header_style'] ?? 'standard') === 'none')>无页眉（隐藏信头）</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">自定义页眉标语</label>
                    <input class="field-input" wire:model="printSettings.header_note" value="{{ $printSettings['header_note'] ?? '' }}" placeholder="可选，如：机密 · 仅供客户参考">
                </div>
            </div>
            <div class="mt-4">
                <label class="field-label mb-2">页眉联系信息显示项</label>
                <div class="flex flex-wrap gap-x-4 gap-y-2 text-sm text-slate-600 dark:text-slate-300">
                    @foreach (['address' => '地址', 'phone' => '电话', 'tax' => '税号', 'bank' => '开户行', 'account' => '账号'] as $hfKey => $hfLabel)
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" class="accent-brand-600" wire:model="printSettings.header_fields" value="{{ $hfKey }}" @checked(in_array($hfKey, $this->headerFields()))> {{ $hfLabel }}</label>
                    @endforeach
                </div>
                <p class="field-help mt-1">勾选后在打印页眉中显示对应联系信息；选「无页眉」则整块信头隐藏。</p>
            </div>
        </section>

        {{-- 操作区 --}}
        <div class="mobile-action-bar fixed bottom-0 inset-x-0 z-40 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur md:static md:bg-transparent md:px-0 md:pb-0 md:pt-5 md:shadow-none md:backdrop-blur-none dark:border-slate-700 dark:bg-slate-900/95 md:dark:bg-transparent">
            <button type="submit"
                    class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                保存
            </button>
            <button type="button" wire:click="saveAndPrint"
                    class="magnetic rounded-xl border border-brand-600 px-5 py-2.5 text-sm font-semibold text-brand-600 hover:bg-brand-50 dark:hover:bg-brand-900/30">
                保存并打印
            </button>
            @if ($docId)
                {{-- v5.10.0：新窗口打印 / 导出 PDF（保存并打印不再自动跳打印页） --}}
                <a href="{{ route('documents.print', $docId) }}" target="_blank" rel="noopener"
                   class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                    打印 / 导出 PDF
                </a>
            @endif
            <a href="{{ route('documents.index') }}"
               class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                取消
            </a>
        </div>
    </form>
</div>
