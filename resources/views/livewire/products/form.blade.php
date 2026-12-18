<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('products.index') }}" class="text-sm text-slate-400 hover:text-brand-500">← 产品库</a>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $productId ? '编辑产品' : '新增产品' }}</h2>
        </div>
    </div>

    {{-- 步骤指示器：同页两步，可点击回跳（前进需产品已落库，由组件守卫） --}}
    <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <ol class="flex flex-wrap items-center gap-2">
            @foreach ([1 => '基本信息', 2 => '上传资料'] as $stepNo => $stepLabel)
                <li>
                    <button type="button" wire:click="goToStep({{ $stepNo }})"
                            class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium transition {{ $currentStep === $stepNo ? 'bg-brand-600 text-white shadow-sm' : 'text-slate-500 hover:bg-slate-100 hover:text-brand-600 dark:text-slate-400 dark:hover:bg-slate-700' }}">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $currentStep === $stepNo ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-300' }}">{{ $stepNo }}</span>
                        <span>{{ $stepLabel }}</span>
                    </button>
                </li>
                @if ($stepNo < 2)
                    <li aria-hidden="true" class="text-slate-300 dark:text-slate-600">→</li>
                @endif
            @endforeach
        </ol>
        <p class="mt-2 text-xs text-slate-400 dark:text-slate-500">第 1 步保存产品后即可上传资料；每步可点击上方节点回跳，已填内容不会丢失。</p>
    </div>

    @if (session('notify'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">{{ session('notify') }}</div>
    @endif

    @if ($currentStep === 1)
        {{-- 第 1 步：基本信息（原字段与校验逐字保留） --}}
        <form wire:submit.prevent="saveAndContinue" class="space-y-6 pb-24 md:pb-0">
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

            <div class="mobile-action-bar fixed bottom-0 inset-x-0 z-40 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur md:static md:bg-transparent md:px-0 md:pb-0 md:pt-5 md:shadow-none md:backdrop-blur-none dark:border-slate-700 dark:bg-slate-900/95 md:dark:bg-transparent">
                <button type="submit" class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                    下一步：上传资料
                </button>
                <a href="{{ route('products.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                    取消
                </a>
            </div>
        </form>

    @elseif ($currentStep === 2)
        {{-- 第 2 步：上传资料（可跳过） --}}
        @if (session('notify_file'))
            <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">{{ session('notify_file') }}</div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 pb-24 shadow-sm dark:border-slate-700 dark:bg-slate-800 md:pb-5">
            <h3 class="mb-1 text-sm font-semibold text-slate-700 dark:text-slate-200">上传资料</h3>
            <p class="mb-4 text-xs text-slate-400 dark:text-slate-500">可直接点「完成」跳过，稍后再到产品档案页补资料。</p>

            <form wire:submit.prevent="uploadWizardFile" class="grid grid-cols-1 gap-3 rounded-xl border border-slate-100 bg-slate-50 p-4 sm:grid-cols-3 dark:border-slate-700 dark:bg-slate-900/50">
                <div>
                    <label class="field-label">附件类型</label>
                    <select class="field-input max-w-full truncate" wire:model="uploadFileType">
                        @foreach ($fileTypeOptions as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('uploadFileType')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="field-label">选择文件（图片 / PDF，≤10MB）</label>
                    <input type="file" class="field-input" wire:model="uploadFile" accept=".jpg,.jpeg,.png,.webp,.pdf">
                    @error('uploadFile')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-3">
                    <label class="field-label">适用产品</label>
                    @include('livewire.products.partials.product-picker', [
                        'searchModel' => 'productSearch',
                        'searchTerm' => $productSearch,
                        'options' => $productOptions,
                        'chips' => $attachedProductChips,
                        'selectedIds' => $attachedProductIds,
                        'toggleMethod' => 'toggleAttachedProduct',
                        'removeMethod' => 'removeAttachedProduct',
                    ])
                    <p class="field-help mt-1 text-slate-500 dark:text-slate-400">默认已选当前产品；输入关键词查找后可多选，一份附件可同时适用多个产品。</p>
                    @error('attachedProductIds')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                    @error('attachedProductIds.*')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" wire:loading.attr="disabled"
                            class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-60">
                        <span wire:loading.remove>＋ 上传附件</span>
                        <span wire:loading>上传中…</span>
                    </button>
                </div>
            </form>

            <div class="mt-5">
                <h4 class="mb-2 text-xs font-semibold text-slate-500 dark:text-slate-400">已上传附件（{{ $wizardFiles->count() }}）</h4>
                @forelse ($wizardFiles as $file)
                    <div class="mb-2 flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <x-file-preview-links
                                :url="$file->url()"
                                :file-name="$file->file_name"
                                :type-label="$file->typeLabel()"
                                :previewable="$file->isPreviewable()"
                                :size="$file->file_size"
                                :show-download="false"
                            />
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-400">暂无附件，可上传说明书（manual）、SDS（msds）或其他资料。</p>
                @endforelse
            </div>
        </section>

        <div class="mt-6 mobile-action-bar fixed bottom-0 inset-x-0 z-40 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-3 shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur md:static md:bg-transparent md:px-0 md:pb-0 md:pt-5 md:shadow-none md:backdrop-blur-none dark:border-slate-700 dark:bg-slate-900/95 md:dark:bg-transparent md:mt-6">
            <button type="button" wire:click="previousStep"
                    class="magnetic rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700">
                ← 上一步
            </button>
            <button type="button" wire:click="finishWizard"
                    class="magnetic rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                完成
            </button>
            <a href="{{ route('products.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">
                稍后再说
            </a>
        </div>
    @endif
</div>
