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
        @include(config("document_types.types.{$type}.form_view"))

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
