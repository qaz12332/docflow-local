{{-- 文档信息 --}}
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
            <input class="field-input" wire:model="docNo" value="{{ $docNo ?? '' }}" placeholder="如 SDS-A50C-001">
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
            <label class="field-label">物品名称（中文）</label>
            <input class="field-input" wire:model="data.prod_cn" value="{{ $data['prod_cn'] ?? '' }}">
        </div>
        <div class="sm:col-span-4">
            <label class="field-label">物品名称（英文）</label>
            <input class="field-input" wire:model="data.prod_en" value="{{ $data['prod_en'] ?? '' }}">
        </div>
    </div>
</section>

{{-- 一、物品与厂商资料 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="mb-2 flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">一、物品与厂商资料</h3>
        <button type="button" wire:click="addItem('msds_items')" class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20">+ 添加</button>
    </div>
    <div class="overflow-x-auto">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400"><tr><th class="px-2 py-1 text-left">项目</th><th class="px-2 py-1 text-left">内容</th><th></th></tr></thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['msds_items'] ?? []) as $i => $r)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">项目</span><input class="field-input" wire:model="data.msds_items.{{ $i }}.item" value="{{ $r['item'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">内容</span><input class="field-input" wire:model="data.msds_items.{{ $i }}.content" value="{{ $r['content'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right"><button type="button" wire:click="removeItem('msds_items', {{ $i }})" class="text-rose-400 hover:text-rose-600">✕</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- 二、危害辨识 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">二、危害辨识数据</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label class="field-label">警示语</label>
            <input class="field-input" wire:model="data.signal_word" value="{{ $data['signal_word'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">象征符号</label>
            <input class="field-input" wire:model="data.symbol" value="{{ $data['symbol'] ?? '' }}">
        </div>
    </div>
    <div class="mt-4 space-y-4">
        <div>
            <label class="field-label">物品危害分类</label>
            <textarea class="field-input" rows="2" wire:model="data.hazard_class">{{ $data['hazard_class'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">危害警告讯息</label>
            <textarea class="field-input" rows="3" wire:model="data.hazard_msgs">{{ $data['hazard_msgs'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">危害防范措施</label>
            <textarea class="field-input" rows="3" wire:model="data.precautions">{{ $data['precautions'] ?? '' }}</textarea>
        </div>
    </div>
</section>

{{-- 三、成分辨识 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="mb-2 flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">三、成分辨识资料</h3>
        <button type="button" wire:click="addItem('components')" class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20">+ 添加</button>
    </div>
    <div class="overflow-x-auto">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400"><tr><th class="px-2 py-1 text-left">成分名称</th><th class="px-2 py-1 text-left">同义名称</th><th class="px-2 py-1 text-left">浓度范围（%）</th><th class="px-2 py-1 text-left">CAS No.</th><th></th></tr></thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['components'] ?? []) as $i => $r)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">成分名称</span><input class="field-input" wire:model="data.components.{{ $i }}.name" value="{{ $r['name'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">同义名称</span><input class="field-input" wire:model="data.components.{{ $i }}.syn" value="{{ $r['syn'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">浓度范围（%）</span><input class="field-input" wire:model="data.components.{{ $i }}.conc" value="{{ $r['conc'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">CAS No.</span><input class="field-input" wire:model="data.components.{{ $i }}.cas" value="{{ $r['cas'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right"><button type="button" wire:click="removeItem('components', {{ $i }})" class="text-rose-400 hover:text-rose-600">✕</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- 四~八 文本段 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">四、急救措施</label>
            <textarea class="field-input" rows="3" wire:model="data.first_aid">{{ $data['first_aid'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">五、灭火措施</label>
            <textarea class="field-input" rows="3" wire:model="data.fire">{{ $data['fire'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">六、泄漏处理方法</label>
            <textarea class="field-input" rows="3" wire:model="data.spill">{{ $data['spill'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">七、安全处置与储存方法</label>
            <textarea class="field-input" rows="3" wire:model="data.handling">{{ $data['handling'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">八、暴露预防措施</label>
            <textarea class="field-input" rows="3" wire:model="data.exposure">{{ $data['exposure'] ?? '' }}</textarea>
        </div>
    </div>
</section>

{{-- 九、物理及化学性质 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="mb-2 flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">九、物理及化学性质</h3>
        <button type="button" wire:click="addItem('physchem')" class="rounded-lg bg-brand-600/10 px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-600/20">+ 添加</button>
    </div>
    <div class="overflow-x-auto">
        <table class="block w-full min-w-0 md:table md:min-w-[640px] text-sm">
            <thead class="hidden md:table-header-group text-xs uppercase tracking-wide text-slate-400"><tr><th class="px-2 py-1 text-left">项目</th><th class="px-2 py-1 text-left">数值</th><th></th></tr></thead>
            <tbody class="block md:table-row-group">
                @foreach (($data['physchem'] ?? []) as $i => $r)
                    <tr class="relative mb-3 block rounded-xl border border-slate-200 bg-slate-50/60 p-3 shadow-sm dark:border-slate-700 md:static md:mb-0 md:table-row md:rounded-none md:border-x-0 md:border-b-0 md:border-t md:border-slate-100 md:bg-transparent md:p-0 md:shadow-none md:dark:border-slate-700">
                        <td class="block py-1 md:table-cell md:p-1 pr-12 md:pr-1"><span class="mobile-field-label md:hidden">项目</span><input class="field-input" wire:model="data.physchem.{{ $i }}.item" value="{{ $r['item'] ?? '' }}"></td>
                        <td class="block py-1 md:table-cell md:p-1"><span class="mobile-field-label md:hidden">数值</span><input class="field-input" wire:model="data.physchem.{{ $i }}.value" value="{{ $r['value'] ?? '' }}"></td>
                        <td class="absolute right-2 top-2 block p-1 text-right md:static md:table-cell md:p-1 md:text-right"><button type="button" wire:click="removeItem('physchem', {{ $i }})" class="text-rose-400 hover:text-rose-600">✕</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- 十~十三 文本段 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">十、安定性及反应性</label>
            <textarea class="field-input" rows="2" wire:model="data.stability">{{ $data['stability'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">十一、毒性资料</label>
            <textarea class="field-input" rows="2" wire:model="data.toxicity">{{ $data['toxicity'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">十二、生态资料</label>
            <textarea class="field-input" rows="2" wire:model="data.eco">{{ $data['eco'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">十三、废弃处置方法</label>
            <textarea class="field-input" rows="2" wire:model="data.disposal">{{ $data['disposal'] ?? '' }}</textarea>
        </div>
    </div>
</section>

{{-- 十四、运送资料 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">十四、运送资料</h3>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div>
            <label class="field-label">运输危害分类</label>
            <input class="field-input" wire:model="data.transport_class" value="{{ $data['transport_class'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">包装分类</label>
            <input class="field-input" wire:model="data.transport_pkg" value="{{ $data['transport_pkg'] ?? '' }}">
        </div>
        <div>
            <label class="field-label">海洋污染物</label>
            <input class="field-input" wire:model="data.transport_marine" value="{{ $data['transport_marine'] ?? '' }}">
        </div>
    </div>
    <div class="mt-4">
        <label class="field-label">特殊运送方法及注意事项</label>
        <textarea class="field-input" rows="2" wire:model="data.transport_note">{{ $data['transport_note'] ?? '' }}</textarea>
    </div>
</section>

{{-- 十五~十六 文本段 --}}
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
    <div class="space-y-4">
        <div>
            <label class="field-label">十五、法规资料</label>
            <textarea class="field-input" rows="3" wire:model="data.regulatory">{{ $data['regulatory'] ?? '' }}</textarea>
        </div>
        <div>
            <label class="field-label">十六、其它数据（参考文献）</label>
            <textarea class="field-input" rows="2" wire:model="data.references">{{ $data['references'] ?? '' }}</textarea>
        </div>
    </div>
</section>
