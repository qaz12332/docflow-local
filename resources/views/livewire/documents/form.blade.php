<div>
    {{-- 头部 --}}
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('documents.index') }}" class="text-sm text-slate-400 hover:text-brand-500">← 文件生成</a>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $meta['label'] ?? '新建文件' }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $docNo ? '文件编号：'.$docNo : '保存后自动生成编号' }}</p>
        </div>
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        {{-- 历史/已下线的单据类型在配置表里可能查不到（config() 返回 null → @include(null) 会 500）。
             这里降级为提示，保证旧数据的编辑页仍可打开，公共字段与打印设置照常可改。 --}}
        {{-- 注意：这里刻意不用行内 php 指令赋值。本文件下方（打印页眉处）有一个 php...endphp 块，
             而 Blade 的 storePhpBlocks 正则是非贪婪配对的，行内写法会与下方的结束标记配成一对、
             把中间几十行整段吞成原始 PHP。改用 if 条件内赋值，规避该编译陷阱。 --}}
        @if (($formView = config("document_types.types.{$type}.form_view")) && view()->exists($formView))
            @include($formView)
        @else
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800 dark:border-amber-700/50 dark:bg-amber-900/20 dark:text-amber-200">
                该文件类型（{{ $type ?? '未知' }}）已不在当前类型配置中，无法显示其专属表单。
                下方的打印设置与基础信息仍可编辑保存，如需完整编辑请联系管理员恢复该类型配置。
            </section>
        @endif

        {{-- 打印微调：纸张 / 页眉 --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">打印设置（纸张 / 页眉微调）</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label">纸张尺寸</label>
                    <select class="field-input" wire:model="printSettings.paper_size">
                        <option value="A4" @selected(($printSettings['paper_size'] ?? 'A4') === 'A4')>A4（210×297mm）</option>
                        <option value="A5" @selected(($printSettings['paper_size'] ?? 'A4') === 'A5')>A5（148×210mm）</option>
                        <option value="LETTER" @selected(($printSettings['paper_size'] ?? 'A4') === 'LETTER')>Letter（216×279mm）</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">页边距</label>
                    <select class="field-input" wire:model="printSettings.margin">
                        <option value="standard" @selected(($printSettings['margin'] ?? 'standard') === 'standard')>标准（14mm）</option>
                        <option value="narrow" @selected(($printSettings['margin'] ?? 'standard') === 'narrow')>窄（10mm）</option>
                        <option value="wide" @selected(($printSettings['margin'] ?? 'standard') === 'wide')>宽（18mm）</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">页眉样式</label>
                    <select class="field-input" wire:model="printSettings.header_style">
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
                @php $__hf = $printSettings['header_fields'] ?? ['address','phone','tax','bank','account']; @endphp
                <div class="flex flex-wrap gap-x-4 gap-y-2 text-sm text-slate-600 dark:text-slate-300">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" class="accent-brand-600" wire:model="printSettings.header_fields" value="address" @checked(in_array('address', $__hf))> 地址</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" class="accent-brand-600" wire:model="printSettings.header_fields" value="phone" @checked(in_array('phone', $__hf))> 电话</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" class="accent-brand-600" wire:model="printSettings.header_fields" value="tax" @checked(in_array('tax', $__hf))> 税号</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" class="accent-brand-600" wire:model="printSettings.header_fields" value="bank" @checked(in_array('bank', $__hf))> 开户行</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" class="accent-brand-600" wire:model="printSettings.header_fields" value="account" @checked(in_array('account', $__hf))> 账号</label>
                </div>
                <p class="field-help mt-1">勾选后在打印页眉中显示对应联系信息；选「无页眉」则整块信头隐藏。</p>
            </div>
        </section>

        {{-- 操作区 --}}
        <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5 dark:border-slate-700">
            <button type="submit"
                    class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                保存
            </button>
            <button type="button" wire:click="saveAndPrint"
                    class="magnetic rounded-xl border border-brand-600 px-5 py-2.5 text-sm font-semibold text-brand-600 hover:bg-brand-50 dark:hover:bg-brand-900/30">
                保存并打印
            </button>
            <a href="{{ route('documents.index') }}"
               class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                取消
            </a>
        </div>
    </form>
</div>
