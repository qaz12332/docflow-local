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

    {{-- 业务概览（按业务流：客户 → 开单 → 跟进 → 对账） --}}
    <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">客户总数</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $stats['customers'] }}</div>
            <div class="mt-1 text-xs text-slate-400">业务起点 · 档案库</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">本月开单</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $stats['docsThisMonth'] }}</div>
            <div class="mt-1 text-xs text-slate-400">报价 / 送货 / 合同等</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">待跟进订单</div>
            <div class="mt-1 text-2xl font-bold text-amber-600 dark:text-amber-400">{{ $stats['ordersPending'] }}</div>
            <div class="mt-1 text-xs text-slate-400">发货 → 对账 → 结款</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="text-sm text-slate-500 dark:text-slate-400">待对账</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $stats['pendingReconcile'] }}</div>
            <div class="mt-1 text-xs text-slate-400">已发货待对账订单</div>
        </div>
    </section>

    {{-- 本月财务脉冲 --}}
    <section class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-emerald-200/70 bg-emerald-50/40 p-4 dark:border-emerald-800/40 dark:bg-emerald-900/10">
            <div class="text-xs text-slate-500 dark:text-slate-400">本月收入</div>
            <div class="mt-1 text-xl font-bold text-emerald-600 dark:text-emerald-400">¥{{ number_format($stats['incomeMonth'], 0) }}</div>
        </div>
        <div class="rounded-2xl border border-rose-200/70 bg-rose-50/40 p-4 dark:border-rose-800/40 dark:bg-rose-900/10">
            <div class="text-xs text-slate-500 dark:text-slate-400">本月成本</div>
            <div class="mt-1 text-xl font-bold text-rose-600 dark:text-rose-400">¥{{ number_format($stats['costMonth'], 0) }}</div>
        </div>
        <div class="rounded-2xl border border-brand-200/70 bg-brand-50/40 p-4 dark:border-brand-800/40 dark:bg-brand-900/10">
            <div class="text-xs text-slate-500 dark:text-slate-400">本月毛利</div>
            <div class="mt-1 text-xl font-bold {{ $stats['profitMonth'] >= 0 ? 'text-brand-600 dark:text-brand-400' : 'text-rose-600' }}">¥{{ number_format($stats['profitMonth'], 0) }}</div>
        </div>
    </section>

    {{-- 快捷待办入口 --}}
    <section>
        <h3 class="mb-4 flex items-center gap-2 text-sm font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
            <flux:icon name="bolt" class="h-4 w-4 text-brand-500" />
            快捷待办
        </h3>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {{-- v1.6.0：最高频操作置顶，brand 主色渐变 + 大按钮，一点直达记账页 --}}
            <a href="{{ route('ledger.index') }}" class="group relative flex min-h-[92px] items-center justify-between gap-4 overflow-hidden rounded-2xl bg-gradient-to-r from-brand-600 via-brand-700 to-brand-900 p-5 text-white shadow-lg shadow-brand-900/20 transition hover:-translate-y-0.5 hover:shadow-xl focus:outline-none focus:ring-2 focus:ring-brand-400 sm:col-span-2 lg:col-span-4">
                <div class="absolute -right-10 -top-12 h-40 w-40 rounded-full bg-white/10 blur-xl"></div>
                <div class="relative">
                    <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-brand-100">
                        <flux:icon name="bolt" class="h-4 w-4" />
                        高频操作
                    </div>
                    <div class="mt-1 text-xl font-bold sm:text-2xl">记一笔支出</div>
                    <div class="mt-0.5 text-xs text-brand-100/90">点一下直达记账页 · 常用项目已按化学品 / 日常分组</div>
                </div>
                <flux:icon name="arrow-right" class="relative h-7 w-7 shrink-0 transition group-hover:translate-x-1" />
            </a>
            <a href="{{ route('orders.index') }}" class="group flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-amber-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">待跟进订单</div>
                    <div class="text-lg font-bold text-amber-600 dark:text-amber-400">{{ $stats['ordersPending'] }} 笔</div>
                </div>
                <flux:icon name="arrow-right" class="h-5 w-5 text-slate-300 transition group-hover:translate-x-1 group-hover:text-brand-500" />
            </a>
            <a href="{{ route('ledger.index') }}" class="group flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">待对账</div>
                    <div class="text-lg font-bold text-slate-900 dark:text-white">{{ $stats['pendingReconcile'] }} 笔</div>
                </div>
                <flux:icon name="arrow-right" class="h-5 w-5 text-slate-300 transition group-hover:translate-x-1 group-hover:text-brand-500" />
            </a>
            <a href="{{ route('documents.index') }}" class="group flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-rose-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">近期到期报价单</div>
                    <div class="text-lg font-bold text-rose-600 dark:text-rose-400">{{ $stats['expiringQuotations'] }} 张</div>
                </div>
                <flux:icon name="arrow-right" class="h-5 w-5 text-slate-300 transition group-hover:translate-x-1 group-hover:text-brand-500" />
            </a>
            <a href="{{ route('documents.index') }}" class="group flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-emerald-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">去开新单</div>
                    <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">报价 / 送货 / 合同…</div>
                </div>
                <flux:icon name="arrow-right" class="h-5 w-5 text-slate-300 transition group-hover:translate-x-1 group-hover:text-brand-500" />
            </a>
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

    {{-- 经营分析 --}}
    <section>
        <h3 class="mb-4 flex items-center gap-2 text-sm font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
            <flux:icon name="chart-pie" class="h-4 w-4 text-brand-500" />
            经营分析
        </h3>
        <div class="grid gap-5 lg:grid-cols-2">

            {{-- 客户贡献度 --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-4 flex items-center justify-between">
                    <h4 class="text-sm font-semibold text-slate-700 dark:text-slate-200">客户贡献度 · Top 5</h4>
                    <span class="text-xs text-slate-400">合计 ¥{{ number_format($analytics['custTotal'], 0) }}</span>
                </div>
                @if ($analytics['topCustomers']->isNotEmpty())
                    <div class="space-y-3">
                        @foreach ($analytics['topCustomers'] as $c)
                            <div>
                                <div class="flex items-center justify-between text-sm">
                                    <span class="truncate font-medium text-slate-800 dark:text-slate-100">{{ $c['name'] }}</span>
                                    <span class="ml-2 shrink-0 text-slate-500 dark:text-slate-400">¥{{ number_format($c['total'], 0) }} · {{ $c['pct'] }}%</span>
                                </div>
                                <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                                    <div class="h-full rounded-full bg-gradient-to-r from-brand-500 to-brand-700 transition-all duration-500" style="width: {{ $c['pct'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="py-6 text-center text-sm text-slate-400">暂无销售收入数据（结款后自动统计）</p>
                @endif
            </div>

            {{-- 产品收入 Top5 --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-4 flex items-center justify-between">
                    <h4 class="text-sm font-semibold text-slate-700 dark:text-slate-200">产品收入 · Top 5</h4>
                    <span class="text-xs text-slate-400">已结款销售订单</span>
                </div>
                @if ($analytics['prodMargin']->isNotEmpty())
                    <div class="space-y-3">
                        @foreach ($analytics['prodMargin'] as $p)
                            @php
                                $prodTotal = $analytics['prodTotal'] ?? 0;
                                $pct = $prodTotal > 0 ? round($p['revenue'] / $prodTotal * 100, 1) : 0;
                            @endphp
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-medium text-slate-800 dark:text-slate-100">{{ $p['name'] }}</div>
                                    <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                                        <div class="h-full rounded-full bg-brand-500" style="width:{{ $pct }}%"></div>
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <div class="text-sm font-bold text-emerald-600 dark:text-emerald-400">¥{{ number_format($p['revenue'], 0) }}</div>
                                    <div class="text-xs text-slate-400">{{ $pct }}%</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="py-6 text-center text-sm text-slate-400">暂无带产品的已结款订单</p>
                @endif
            </div>

            {{-- 应收账龄 --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-4 flex items-center justify-between">
                    <h4 class="text-sm font-semibold text-slate-700 dark:text-slate-200">应收账龄</h4>
                    <span class="text-xs text-slate-400">未结款 ¥{{ number_format($analytics['arTotal'], 0) }}</span>
                </div>
                @if ($analytics['arTotal'] > 0)
                    <div class="space-y-2.5">
                        @foreach ($analytics['arBuckets'] as $b)
                            @php
                                $pct = $analytics['arTotal'] > 0 ? round($b['amount'] / $analytics['arTotal'] * 100) : 0;
                                $isOverdue = $b['label'] === '90天以上';
                            @endphp
                            <div class="flex items-center gap-3">
                                <span class="w-16 shrink-0 text-xs text-slate-500 dark:text-slate-400">{{ $b['label'] }}</span>
                                <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                                    <div class="h-full rounded-full {{ $isOverdue ? 'bg-rose-500' : 'bg-amber-500' }} transition-all duration-500" style="width: {{ $pct }}%"></div>
                                </div>
                                <span class="w-20 shrink-0 text-right text-xs text-slate-600 dark:text-slate-300">¥{{ number_format($b['amount'], 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="py-6 text-center text-sm text-slate-400">无未结款应收 👍</p>
                @endif
            </div>

            {{-- 库存预警 --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-4 flex items-center justify-between">
                    <h4 class="text-sm font-semibold text-slate-700 dark:text-slate-200">库存预警 · 低位 Top</h4>
                    <span class="text-xs text-slate-400">按库存升序</span>
                </div>
                @if ($analytics['inventory']->isNotEmpty())
                    <div class="space-y-2">
                        @foreach ($analytics['inventory'] as $inv)
                            <div class="flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 {{ $inv['level'] === 'out' ? 'bg-rose-50 dark:bg-rose-900/20' : ($inv['level'] === 'low' ? 'bg-amber-50 dark:bg-amber-900/20' : '') }}">
                                <span class="truncate text-sm text-slate-800 dark:text-slate-100">{{ $inv['name'] }}</span>
                                <div class="flex shrink-0 items-center gap-2">
                                    <span class="text-sm font-medium text-slate-600 dark:text-slate-300">{{ number_format($inv['qty'], 1) }}{{ $inv['unit'] ? ' ' . $inv['unit'] : '' }}</span>
                                    @if ($inv['level'] === 'out')
                                        <span class="rounded-full bg-rose-500 px-2 py-0.5 text-[11px] font-semibold text-white">缺货</span>
                                    @elseif ($inv['level'] === 'low')
                                        <span class="rounded-full bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white">偏低</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="py-6 text-center text-sm text-slate-400">暂无库存记录</p>
                @endif
            </div>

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
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $o->customer?->name ?? '—' }}</td>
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
