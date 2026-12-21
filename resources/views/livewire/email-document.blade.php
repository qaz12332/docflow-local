<div class="mx-auto max-w-2xl">
        <div class="mb-6">
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">发送文档邮件</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">将以下业务单据以 PDF 附件形式发送给客户</p>
        </div>

        {{-- 单据概要 --}}
        <div class="mb-6 flex flex-col gap-1 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="flex items-center justify-between">
                <span class="inline-flex items-center rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
                    {{ $document->typeLabel() }}
                </span>
                <span class="text-xs text-slate-400">{{ $document->issued_date?->format('Y-m-d') ?? '—' }}</span>
            </div>
            <div class="mt-2 text-sm font-semibold text-slate-900 dark:text-white">{{ $document->doc_no }}</div>
            <div class="text-sm text-slate-600 dark:text-slate-300">{{ $document->title }}</div>
            <div class="text-xs text-slate-400">往来方：{{ $document->customer?->name ?? '—' }}</div>
        </div>

        {{-- 发送结果提示 --}}
        @if ($statusMessage)
            <div class="mb-5 flex items-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium
                {{ $sent ? 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-700 dark:bg-rose-900/30 dark:text-rose-300' }}">
                <flux:icon name="{{ $sent ? 'check-circle' : 'exclamation-triangle' }}" class="h-5 w-5" />
                {{ $statusMessage }}
            </div>
        @endif

        <form wire:submit="send" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="mb-4">
                <label class="field-label" for="to">收件人邮箱</label>
                <input id="to" type="email" wire:model="to" placeholder="client@example.com"
                       class="field-input w-full @error('to') border-rose-400 @enderror" wire:loading.class="opacity-60">
                @error('to')<p class="mt-1 text-xs text-rose-500">{{ $message }}</p>@enderror
            </div>

            <div class="mb-4">
                <label class="field-label" for="subject">邮件主题</label>
                <input id="subject" type="text" wire:model="subject"
                       class="field-input w-full @error('subject') border-rose-400 @enderror" wire:loading.class="opacity-60">
                @error('subject')<p class="mt-1 text-xs text-rose-500">{{ $message }}</p>@enderror
            </div>

            <div class="mb-5">
                <label class="field-label" for="body">邮件正文</label>
                <textarea id="body" rows="8" wire:model="body"
                          class="field-input w-full resize-y @error('body') border-rose-400 @enderror" wire:loading.class="opacity-60"></textarea>
                @error('body')<p class="mt-1 text-xs text-rose-500">{{ $message }}</p>@enderror
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" wire:loading.attr="disabled"
                        class="magnetic inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:opacity-60">
                    <span wire:loading.remove><flux:icon name="paper-airplane" class="h-4 w-4" /> 发送邮件</span>
                    <span wire:loading>发送中…</span>
                </button>
                <a href="{{ route('documents.print', $document->id) }}" target="_blank"
                   class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                    预览 PDF
                </a>
                <a href="{{ route('files.index') }}"
                   class="ml-auto text-sm font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">返回附件与资料</a>
            </div>
        </form>

        <p class="mt-4 text-xs text-slate-400">
            提示：发送前请确认「系统设置」中已配置有效的 SMTP 发信账号；当前若使用 log 驱动，邮件将仅记录到运行日志而不真正发出。
        </p>
    </div>

