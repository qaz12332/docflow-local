<div>
    {{-- 头部 --}}
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('products.index') }}" class="text-sm text-slate-400 hover:text-brand-500">← 产品库</a>
            <h2 class="mt-1 max-w-full truncate text-2xl font-bold text-slate-900 dark:text-white" title="{{ $product->name }}">{{ $product->name }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ $product->code ? '编号 '.$product->code.' · ' : '' }}{{ $product->category ?? '未分类' }}
                @if($product->series)· {{ $product->series }} @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('products.edit', $product->id) }}"
               class="magnetic inline-flex min-h-11 items-center rounded-xl border border-brand-600 px-4 py-2.5 text-sm font-semibold text-brand-600 hover:bg-brand-50 dark:hover:bg-brand-900/30">
                编辑产品
            </a>
            <button type="button" wire:click="deleteProduct" wire:confirm="确定删除该产品？该操作不可恢复。"
                    class="inline-flex min-h-11 items-center rounded-xl border border-rose-300 px-4 py-2.5 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-800 dark:hover:bg-rose-900/20">
                删除产品
            </button>
        </div>
    </div>

    @if (session('notify_file'))
        <div class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
            {{ session('notify_file') }}
        </div>
    @endif

    {{-- 产品信息 --}}
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">产品信息</h3>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <div class="field-label">分类</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $product->category ?: '—' }}</div>
            </div>
            <div>
                <div class="field-label">药水系列</div>
                <div class="long-name mt-1 text-sm text-slate-700 dark:text-slate-200" title="{{ $product->series ?: '—' }}">{{ $product->series ?: '—' }}</div>
            </div>
            <div>
                <div class="field-label">规格 / 单位</div>
                <div class="long-name mt-1 text-sm text-slate-700 dark:text-slate-200" title="{{ trim(($product->spec ?? '') . ' ' . ($product->unit ?? '')) ?: '—' }}">{{ trim(($product->spec ?? '') . ' ' . ($product->unit ?? '')) ?: '—' }}</div>
            </div>
            <div>
                <div class="field-label">标准售价</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $product->price !== null ? '¥'.number_format($product->price, 2) : '—' }}</div>
            </div>
            <div>
                <div class="field-label">成本价</div>
                <div class="mt-1 text-sm text-slate-700 dark:text-slate-200">{{ $product->cost !== null ? '¥'.number_format($product->cost, 2) : '—' }}</div>
            </div>
            <div class="sm:col-span-2">
                <div class="field-label">默认供应商</div>
                <div class="long-name mt-1 text-sm text-slate-700 dark:text-slate-200" title="{{ $product->supplier ?: '—' }}">{{ $product->supplier ?: '—' }}</div>
            </div>
            @if($product->remark)
                <div class="sm:col-span-2 lg:col-span-4">
                    <div class="field-label">备注</div>
                    <div class="mt-1 whitespace-pre-line break-words text-sm text-slate-700 dark:text-slate-200" title="{{ $product->remark }}">{{ $product->remark }}</div>
                </div>
            @endif
        </div>
    </section>

    {{-- 产品资料（一份资料可适用多个产品） --}}
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <h3 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">产品附件（{{ $files->count() }}）</h3>

        <form wire:submit.prevent="uploadAttachment" class="mb-5 grid grid-cols-1 gap-3 rounded-xl border border-slate-100 bg-slate-50 p-4 sm:grid-cols-3 dark:border-slate-700 dark:bg-slate-900/50">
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
                <p class="field-help mt-1 text-slate-500 dark:text-slate-400">默认已选当前产品；输入关键词查找后可多选，资料对所有已选产品可见。</p>
                @error('attachedProductIds')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                @error('attachedProductIds.*')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-3">
                <button type="submit" wire:loading.attr="disabled"
                        class="magnetic inline-flex min-h-11 items-center rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-60">
                    <span wire:loading.remove>＋ 上传附件</span>
                    <span wire:loading>上传中…</span>
                </button>
            </div>
        </form>

        @forelse($files as $file)
            <div class="mb-3 rounded-xl border border-slate-100 p-3 dark:border-slate-700">
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <x-file-preview-links
                            :url="$file->url()"
                            :file-name="$file->file_name"
                            :type-label="$file->typeLabel()"
                            :previewable="$file->isPreviewable()"
                            :size="$file->file_size"
                        />
                    </div>
                    <button wire:click="deleteFile({{ $file->id }})" wire:confirm="确定删除该附件？"
                            class="mt-2 shrink-0 text-sm font-medium text-rose-500 hover:text-rose-600">删除</button>
                </div>

                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                    <span>适用产品：</span>
                    @foreach ($file->products as $linkedProduct)
                        <span class="inline-block max-w-[180px] truncate rounded-md bg-slate-100 px-2 py-0.5 align-bottom text-slate-600 dark:bg-slate-700 dark:text-slate-300" title="{{ $linkedProduct->name }}">{{ $linkedProduct->name }}</span>
                    @endforeach
                    @if ($editingFileId !== $file->id)
                        <button type="button" wire:click="editFileProducts({{ $file->id }})"
                                class="font-medium text-brand-600 hover:text-brand-700">编辑适用产品</button>
                    @endif
                </div>

                @if ($editingFileId === $file->id)
                    <div class="mt-3 rounded-lg border border-slate-100 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-900/40">
                        @include('livewire.products.partials.product-picker', [
                            'searchModel' => 'editProductSearch',
                            'searchTerm' => $editProductSearch,
                            'options' => $editProductOptions,
                            'chips' => $editProductChips,
                            'selectedIds' => $editProductIds,
                            'toggleMethod' => 'toggleEditProduct',
                            'removeMethod' => 'removeEditProduct',
                        ])
                        @error('editProductIds')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                        @error('editProductIds.*')<p class="field-help text-rose-500">{{ $message }}</p>@enderror
                        <div class="mt-3 flex items-center gap-2">
                            <button type="button" wire:click="updateFileProducts({{ $file->id }})"
                                    class="magnetic inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">保存</button>
                            <button type="button" wire:click="cancelFileProductsEdit"
                                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700">取消</button>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <p class="text-sm text-slate-400">暂无附件，可上传说明书（manual）、SDS（msds）或其他资料。</p>
        @endforelse
    </section>
</div>
