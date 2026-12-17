{{-- 基本信息 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">文档信息</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label">选择产品（自动带出编号与名称，留空可手填）</label>
            <select class="field-input max-w-full truncate" wire:model="selectedProductId">
                <option value="">— 手动输入 / 不在产品库 —</option>
                @foreach ($productOptions as $p)
                    <option value="{{ $p->id }}" @selected($selectedProductId == $p->id)>{{ $p->name }}@if($p->code)（{{ $p->code }}）@endif</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label">文件编号（产品代码）</label>
            <input class="field-input" wire:model="docNo" value="{{ $docNo ?? '' }}" placeholder="如 PDS-NiP66-001">
        </div>
        <div>
            <label class="field-label">版本</label>
            <input class="field-input" wire:model="data.version" value="{{ $data['version'] ?? 'A' }}">
        </div>
        <div>
            <label class="field-label">生效日期</label>
            <input type="date" class="field-input" wire:model="data.effective_date" value="{{ $data['effective_date'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">产品名称（中文）</label>
            <input class="field-input" wire:model="data.prod_cn" value="{{ $data['prod_cn'] ?? '' }}">
        </div>
        <div class="sm:col-span-4">
            <label class="field-label">产品名称（英文）</label>
            <input class="field-input" wire:model="data.prod_en" value="{{ $data['prod_en'] ?? '' }}">
        </div>
    </div>
</section>

{{-- 简介 / 特点 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">一、简介</label>
            <textarea class="field-input" rows="3" wire:model="data.intro">{{ $data['intro'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">二、镀层特点</label>
            <textarea class="field-input" rows="3" wire:model="data.features">{{ $data['features'] ?? '' }}</textarea>
        </div>
    </div>
</section>

{{-- 三、药液组成及操作条件 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">三、药液组成及操作条件</h3>

    <div class="mb-2 flex items-center justify-between">
        <span class="text-xs font-medium text-slate-500">操作项目 / 范围 / 标准</span>
        <button type="button" wire:click="addItem('conditions')" class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20">+ 添加</button>
    </div>
    <div class="overflow-x-auto mb-4">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400"><tr><th class="px-2 py-1 text-left">操作项目</th><th class="px-2 py-1 text-left">范围</th><th class="px-2 py-1 text-left">标准</th><th></th></tr></thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['conditions'] ?? []) as $i => $r)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">操作项目</span><input class="field-input" wire:model="data.conditions.{{ $i }}.project" value="{{ $r['project'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">范围</span><input class="field-input" wire:model="data.conditions.{{ $i }}.range" value="{{ $r['range'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">标准</span><input class="field-input" wire:model="data.conditions.{{ $i }}.standard" value="{{ $r['standard'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right"><button type="button" wire:click="removeItem('conditions', {{ $i }})" class="text-rose-400 hover:text-rose-600">✕</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mb-2 flex items-center justify-between">
        <span class="text-xs font-medium text-slate-500">3.1 开缸物料明细</span>
        <button type="button" wire:click="addItem('startup_materials')" class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20">+ 添加</button>
    </div>
    <div class="overflow-x-auto mb-4">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400"><tr><th class="px-2 py-1 text-left">物料名称</th><th class="px-2 py-1 text-left">开缸用量</th><th class="px-2 py-1 text-left">存放稳定期</th><th></th></tr></thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['startup_materials'] ?? []) as $i => $r)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">物料名称</span><input class="field-input" wire:model="data.startup_materials.{{ $i }}.name" value="{{ $r['name'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">开缸用量</span><input class="field-input" wire:model="data.startup_materials.{{ $i }}.amount" value="{{ $r['amount'] ?? '' }}" inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">存放稳定期</span><input class="field-input" wire:model="data.startup_materials.{{ $i }}.shelf" value="{{ $r['shelf'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right"><button type="button" wire:click="removeItem('startup_materials', {{ $i }})" class="text-rose-400 hover:text-rose-600">✕</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mb-2 flex items-center justify-between">
        <span class="text-xs font-medium text-slate-500">3.2 配槽及补充物料明细</span>
        <button type="button" wire:click="addItem('replenish_materials')" class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20">+ 添加</button>
    </div>
    <div class="overflow-x-auto">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400"><tr><th class="px-2 py-1 text-left">物料名称</th><th class="px-2 py-1 text-left">补充量</th><th class="px-2 py-1 text-left">存放稳定期</th><th></th></tr></thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['replenish_materials'] ?? []) as $i => $r)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">物料名称</span><input class="field-input" wire:model="data.replenish_materials.{{ $i }}.name" value="{{ $r['name'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">补充量</span><input class="field-input" wire:model="data.replenish_materials.{{ $i }}.amount" value="{{ $r['amount'] ?? '' }}" inputmode="decimal"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">存放稳定期</span><input class="field-input" wire:model="data.replenish_materials.{{ $i }}.shelf" value="{{ $r['shelf'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right"><button type="button" wire:click="removeItem('replenish_materials', {{ $i }})" class="text-rose-400 hover:text-rose-600">✕</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- 四~六 文本段 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">四、设备</label>
            <textarea class="field-input" rows="3" wire:model="data.equipment">{{ $data['equipment'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">五、建浴步骤</label>
            <textarea class="field-input" rows="3" wire:model="data.bath_steps">{{ $data['bath_steps'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">六、药液补充及维护</label>
            <textarea class="field-input" rows="3" wire:model="data.maintenance">{{ $data['maintenance'] ?? '' }}</textarea>
        </div>
    </div>
</section>

{{-- 七、包装 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="mb-2 flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">七、包装</h3>
        <button type="button" wire:click="addItem('packaging')" class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20">+ 添加</button>
    </div>
    <div class="overflow-x-auto">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400"><tr><th class="px-2 py-1 text-left">物料名称</th><th class="px-2 py-1 text-left">包装规格</th><th></th></tr></thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['packaging'] ?? []) as $i => $r)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">物料名称</span><input class="field-input" wire:model="data.packaging.{{ $i }}.name" value="{{ $r['name'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">包装规格</span><input class="field-input" wire:model="data.packaging.{{ $i }}.spec" value="{{ $r['spec'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right"><button type="button" wire:click="removeItem('packaging', {{ $i }})" class="text-rose-400 hover:text-rose-600">✕</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- 八~十 文本段 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">八、存储和处理</label>
            <textarea class="field-input" rows="3" wire:model="data.storage">{{ $data['storage'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">九、异常处理</label>
            <textarea class="field-input" rows="3" wire:model="data.troubleshooting">{{ $data['troubleshooting'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">十、技术支持</label>
            <textarea class="field-input" rows="2" wire:model="data.tech_support">{{ $data['tech_support'] ?? '' }}</textarea>
        </div>
    </div>
</section>
