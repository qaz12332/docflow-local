<div class="mx-auto max-w-3xl">
    <div class="rounded-3xl border border-slate-200 bg-white p-10 text-center dark:border-slate-800 dark:bg-slate-900">
        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-900/30 dark:text-brand-400">
            <flux:icon name="{{ $icon }}" class="h-8 w-8" />
        </div>
        <h2 class="mt-6 text-2xl font-bold text-slate-900 dark:text-white">{{ $title }}</h2>
        <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-slate-500 dark:text-slate-400">{{ $description }}</p>
        <div class="mt-6 inline-flex items-center gap-2 rounded-full bg-amber-50 px-4 py-1.5 text-sm font-medium text-amber-700 dark:bg-amber-900/30 dark:text-amber-400">
            <flux:icon name="clock" class="h-4 w-4" />
            模块建设中
        </div>
    </div>
</div>
