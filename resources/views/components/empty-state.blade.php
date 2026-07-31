@props(['icon' => 'inbox-stack', 'cta' => null])

<div class="flex flex-col items-center justify-center px-5 py-12 text-center">
    <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-300 dark:bg-slate-700/40 dark:text-slate-500">
        <flux:icon name="{{ $icon }}" class="h-7 w-7" />
    </div>
    <p class="mt-3 max-w-sm text-sm text-slate-400">{{ $slot }}</p>
    @if ($cta)
        <a href="{{ $cta['url'] }}"
           class="mt-4 magnetic rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
            {{ $cta['label'] }}
        </a>
    @endif
</div>
