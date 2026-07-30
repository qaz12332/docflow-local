<div class="mx-auto max-w-7xl space-y-8">

    {{-- 欢迎区 --}}
    <section class="relative overflow-hidden rounded-3xl border border-slate-200 bg-gradient-to-br from-brand-600 via-brand-700 to-brand-900 p-8 text-white shadow-xl shadow-brand-900/20 dark:border-slate-800">
        <div class="absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -bottom-20 -left-10 h-48 w-48 rounded-full bg-white/5 blur-2xl"></div>

        <div class="relative flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex items-center gap-2 text-sm font-medium text-brand-100">
                    <flux:icon name="sparkles" class="h-4 w-4" />
                    <span>自动化业务管理系统</span>
                </div>
                <h2 class="mt-3 text-3xl font-bold tracking-tight">
                    欢迎使用 {{ $company?->company_name ?? '优镀文件管理系统' }}
                </h2>
                <p class="mt-2 max-w-xl text-sm leading-relaxed text-brand-100/90">
                    一站式管理商务文件生成、客户资料、订单跟进与经营记账。非技术人员也能轻松上手，所有数据本地存储、安全可控。
                </p>
            </div>

            @if ($company?->logo_path)
                <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-2xl bg-white/95 p-3 shadow-lg">
                    <img src="{{ asset('storage/' . $company->logo_path) }}" alt="Logo" class="max-h-full max-w-full object-contain">
                </div>
            @endif
        </div>
    </section>

    {{-- 模块入口 --}}
    <section>
        <h3 class="mb-4 text-sm font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">功能模块</h3>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($modules as $m)
                <a href="{{ route($m['route']) }}"
                   class="group relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 transition-all duration-300 hover:-translate-y-1 hover:shadow-xl dark:border-slate-800 dark:bg-slate-900">
                    <div class="absolute inset-x-0 -top-px h-1 bg-gradient-to-r {{ $m['color'] }} opacity-0 transition-opacity duration-300 group-hover:opacity-100"></div>
                    <div class="flex items-center gap-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-gradient-to-br {{ $m['color'] }} text-white shadow-md">
                            <flux:icon name="{{ $m['icon'] }}" class="h-6 w-6" />
                        </div>
                        <div>
                            <div class="text-base font-semibold text-slate-900 dark:text-white">{{ $m['label'] }}</div>
                        </div>
                    </div>
                    <p class="mt-4 text-sm leading-relaxed text-slate-500 dark:text-slate-400">{{ $m['desc'] }}</p>
                    <div class="mt-4 flex items-center gap-1 text-sm font-medium text-brand-600 opacity-0 transition-all duration-300 group-hover:opacity-100 dark:text-brand-400">
                        进入模块
                        <flux:icon name="arrow-right" class="h-4 w-4" />
                    </div>
                </a>
            @endforeach
        </div>
    </section>

    {{-- 阶段提示 --}}
    <section class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-400">
        <div class="flex items-start gap-3">
            <flux:icon name="information-circle" class="mt-0.5 h-5 w-5 shrink-0 text-brand-500" />
            <div>
                <p class="font-medium text-slate-700 dark:text-slate-300">当前为阶段 0：项目脚手架已完成</p>
                <p class="mt-1 leading-relaxed">
                    各业务模块将在后续阶段逐步实现。下方「系统设置」已可查看与编辑公司表头信息（用于所有生成文件的统一抬头）。
                </p>
            </div>
        </div>
    </section>

</div>
