@props(['steps' => [], 'title' => '流程进度'])

@if (! empty($steps))
    <nav aria-label="业务流程步骤" class="mb-5 rounded-2xl border border-slate-200 bg-slate-50/70 px-4 py-3 dark:border-slate-700 dark:bg-slate-800/60">
        <div class="mb-2 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ $title }}</div>
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach ($steps as $step)
                @php
                    $state = $step['state'] ?? 'todo';
                    $label = $step['label'] ?? ($step['key'] ?? '');
                    $url = $step['url'] ?? null;
                    $cls = $state === 'current'
                        ? 'bg-brand-600 text-white font-semibold shadow-sm'
                        : ($state === 'done'
                            ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'
                            : 'bg-white text-slate-400 dark:bg-slate-700/40 dark:text-slate-400');
                @endphp
                @if (! empty($url))
                    <a href="{{ $url }}"
                       @if ($state === 'current') aria-current="step" @endif
                       class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-sm transition hover:brightness-95 {{ $cls }}">
                        <span class="tabular-nums">{{ $loop->iteration }}</span>
                        <span>{{ $label }}</span>
                        @if ($state === 'done')<span aria-hidden="true">✓</span>@endif
                    </a>
                @else
                    <span
                        @if ($state === 'current') aria-current="step" @endif
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-sm {{ $cls }}">
                        <span class="tabular-nums">{{ $loop->iteration }}</span>
                        <span>{{ $label }}</span>
                        @if ($state === 'done')<span aria-hidden="true">✓</span>@endif
                    </span>
                @endif
                @if (! $loop->last)
                    <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">→</span>
                @endif
            @endforeach
        </div>
    </nav>
@endif
