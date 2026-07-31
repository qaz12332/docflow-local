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

    {{-- 数据概览 --}}
    <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">客户 / 订单</div>
            <div class="mt-1 flex items-baseline gap-2">
                <span class="text-2xl font-bold text-slate-900 dark:text-white">{{ $stats['customers'] }}</span>
                <span class="text-sm text-slate-400">/</span>
                <span class="text-2xl font-bold text-slate-900 dark:text-white">{{ $stats['orders'] }}</span>
            </div>
            <div class="mt-1 text-xs text-amber-600 dark:text-amber-400">{{ $stats['ordersPending'] }} 笔待结款</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">文件总数</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $stats['documents'] }}</div>
            <div class="mt-1 text-xs text-slate-400">各类业务单据</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">收入 / 成本</div>
            <div class="mt-1 flex items-baseline gap-2 text-lg font-bold">
                <span class="text-emerald-600 dark:text-emerald-400">¥{{ number_format($stats['income'],0) }}</span>
                <span class="text-sm text-slate-400">/</span>
                <span class="text-rose-600 dark:text-rose-400">¥{{ number_format($stats['cost'],0) }}</span>
            </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">毛利</div>
            <div class="mt-1 text-2xl font-bold {{ $stats['profit'] >= 0 ? 'text-brand-600 dark:text-brand-400' : 'text-rose-600' }}">¥{{ number_format($stats['profit'],0) }}</div>
            <div class="mt-1 text-xs text-slate-400">收入 − 成本</div>
        </div>
    </section>

    {{-- 近 6 月经营趋势 --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">近 6 月经营趋势</h3>
            <div class="flex items-center gap-3 text-xs text-slate-500 dark:text-slate-400">
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>收入</span>
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-rose-500"></span>成本</span>
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-brand-600"></span>毛利</span>
            </div>
        </div>
        <svg viewBox="0 0 320 96" class="mt-3 h-24 w-full" role="img" aria-label="经营趋势图">
            <polyline fill="none" stroke="#10b981" stroke-width="2.5" points="{{ implode(' ', $trend['income']) }}" />
            <polyline fill="none" stroke="#f43f5e" stroke-width="2.5" points="{{ implode(' ', $trend['cost']) }}" />
            <polyline fill="none" stroke="#2563eb" stroke-width="2.5" points="{{ implode(' ', $trend['profit']) }}" />
        </svg>
        <div class="mt-2 flex justify-between text-[11px] text-slate-400">
            @foreach ($trend['labels'] as $l)<span>{{ $l }}</span>@endforeach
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

    {{-- 待办提醒 --}}
    @if ($pendingOrders->isNotEmpty())
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
            <flux:icon name="bell-alert" class="h-5 w-5 text-amber-500" />
            订单待办（{{ $pendingOrders->count() }} 笔未结款）
        </h3>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-700/40"><tr><th class="px-3 py-2">订单号</th><th class="px-3 py-2">客户</th><th class="px-3 py-2">状态</th><th class="px-3 py-2">金额</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach ($pendingOrders as $o)
                        <tr>
                            <td class="px-3 py-2 font-medium text-slate-800 dark:text-slate-100">{{ $o->order_no }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $o->customer->name ?? '—' }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ \App\Models\Order::statusLabel($o->status) }}</td>
                            <td class="px-3 py-2 text-slate-800 dark:text-slate-100">¥{{ number_format($o->total_amount,2) }}</td>
                            <td class="px-3 py-2 text-right"><a href="{{ route('orders.edit', $o->id) }}" class="text-brand-600 hover:text-brand-700 dark:text-brand-400">处理</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif

    {{-- 阶段提示 --}}
    <section class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-400">
        <div class="flex items-start gap-3">
            <flux:icon name="information-circle" class="mt-0.5 h-5 w-5 shrink-0 text-brand-500" />
            <div>
                <p class="font-medium text-slate-700 dark:text-slate-300">模块一～五已上线（v{{ config('version.app') }}）</p>
                <p class="mt-1 leading-relaxed">
                    文件自动生成、客户、订单、记账、文件资源五大模块均已可用。下方「系统设置」可查看与编辑公司表头信息（用于所有生成文件的统一抬头）。
                </p>
            </div>
        </div>
    </section>

</div>
