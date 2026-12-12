<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('products.index') }}" class="text-sm text-slate-400 hover:text-brand-500">← 产品库</a>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $productId ? '编辑产品' : '新增产品' }}</h2>
        </div>
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">基本信息</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="field-label">产品编号</label>
                    <input class="field-input" wire:model="code" value="{{ $code }}" placeholder="如 P-001">
                    <p class="field-help">新增时自动生成（P-xxx），可手动修改，留空则由系统生成。</p>
                </div>
                <div>
                    <label class="field-label">产品名称 <span class="text-rose-500">*</span></label>
                    <input class="field-input" wire:model="name" value="{{ $name }}">
                    @error('name')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label">分类</label>
                    <input class="field-input" wire:model="category" value="{{ $category }}" placeholder="如 镀液 / 添加剂 / 预处理">
                </div>
                <div>
                    <label class="field-label">药水系列</label>
                    <input class="field-input" wire:model="series" value="{{ $series }}" placeholder="如 Plater 系列 / 镀镍系列">
                    <p class="field-help">自由文本，可与分类叠加筛选。</p>
                </div>
                <div>
                    <label class="field-label">规格</label>
                    <input class="field-input" wire:model="spec" value="{{ $spec }}" placeholder="如 1L/瓶">
                </div>
                <div>
                    <label class="field-label">单位</label>
                    <input class="field-input" wire:model="unit" value="{{ $unit }}" placeholder="桶 / 瓶 / L / kg / 件">
                </div>
                <div>
                    <label class="field-label">标准售价</label>
                    <input class="field-input" wire:model="price" value="{{ $price }}" placeholder="0.00" inputmode="decimal">
                    @error('price')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label">成本价</label>
                    <input class="field-input" wire:model="cost" value="{{ $cost }}" placeholder="0.00（用于毛利分析）" inputmode="decimal">
                    @error('cost')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="field-label">默认供应商</label>
                    <input class="field-input" wire:model="supplier" value="{{ $supplier }}">
                </div>
            </div>
        </section>

        <section>
            <label class="field-label">备注</label>
            <textarea rows="3" class="field-input" wire:model="remark">{{ $remark }}</textarea>
        </section>

        <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5 dark:border-slate-700">
            <button type="submit" class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                保存
            </button>
            <a href="{{ route('products.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                取消
            </a>
        </div>
    </form>
</div>
