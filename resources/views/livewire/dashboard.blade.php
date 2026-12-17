<div class="mx-auto max-w-6xl space-y-6">

    {{-- 欢迎横幅（v3.1.0）：恢复品牌渐变与 Logo，保持紧凑、不回到十几块堆一屏 --}}
    <section id="welcome-banner" class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-brand-600 via-brand-700 to-brand-900 px-6 py-5 text-white shadow-lg shadow-brand-900/20">
        <div class="pointer-events-none absolute -right-14 -top-16 h-44 w-44 rounded-full bg-white/10 blur-2xl"></div>
        <div class="pointer-events-none absolute -bottom-16 -left-10 h-36 w-36 rounded-full bg-white/5 blur-2xl"></div>

        <div class="relative flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-center gap-2 text-xs font-medium text-brand-100">
                    <flux:icon name="sparkles" class="h-4 w-4" />
                    <span>自动化业务管理系统</span>
                </div>
                <h1 class="mt-2 max-w-full truncate text-xl font-bold tracking-tight sm:text-2xl" title="欢迎使用 {{ \App\Support\CompanyBrand::displayName($company) }}">欢迎使用 {{ \App\Support\CompanyBrand::displayName($company) }}</h1>
                <p class="mt-1 text-xs text-brand-100/90">{{ now()->format('Y-m-d') }} · v{{ config('version.app') }} · 一站式管理单据、客户、订单与经营记账</p>
            </div>

            @if ($company?->logo_path)
                <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl bg-white/95 p-2 shadow-lg sm:h-20 sm:w-20">
                    <img src="{{ asset('storage/' . $company->logo_path) }}" alt="Logo" class="max-h-full max-w-full object-contain">
                </div>
            @endif
        </div>
    </section>

    {{-- ① 今日待办：按客户汇总的未结款应收 --}}
    <section id="today-todo" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-700">
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900 dark:text-white">
                今日待办 · 该催款客户
                <span class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-600 dark:bg-rose-900/20 dark:text-rose-400">{{ $arTodoCount }}</span>
            </h2>
            @if($arTodoCount > 1)
                <div class="flex items-center gap-1 rounded-lg bg-slate-100 p-0.5 text-xs dark:bg-slate-700/50" role="group" aria-label="应收排序">
                    <button type="button" wire:click="setArSort('aging')"
                            class="min-h-11 min-w-11 rounded-md px-2.5 py-1 font-medium transition {{ $arSort === 'aging' ? 'bg-white text-brand-600 shadow-sm dark:bg-slate-600 dark:text-brand-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}">账龄</button>
                    <button type="button" wire:click="setArSort('amount')"
                            class="min-h-11 min-w-11 rounded-md px-2.5 py-1 font-medium transition {{ $arSort === 'amount' ? 'bg-white text-brand-600 shadow-sm dark:bg-slate-600 dark:text-brand-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}">金额</button>
                </div>
            @endif
        </div>

        @if($arTodoCount > 0)
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                @foreach($receivables as $row)
                    <li>
                        <a href="{{ $row['url'] }}" class="group flex flex-wrap items-center justify-between gap-3 px-5 py-3 transition hover:bg-slate-50 dark:hover:bg-slate-700/30">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="block max-w-[200px] truncate font-semibold {{ $row['days'] > 90 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-800 dark:text-slate-100' }}" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $row['days'] > 90 ? 'bg-rose-50 text-rose-600 dark:bg-rose-900/20 dark:text-rose-400' : 'bg-amber-50 text-amber-600 dark:bg-amber-900/20 dark:text-amber-400' }}">{{ $row['bucket'] }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                    欠款 ¥{{ number_format($row['amount'], 2) }} · 账龄 {{ $row['days'] }} 天 · 最近一笔 {{ $row['last_date'] }}
                                </p>
                            </div>
                            <span class="shrink-0 text-xs font-medium text-brand-600 dark:text-brand-400 group-hover:underline">查看 →</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="px-5 py-8 text-center text-sm text-slate-400">今天没有需要催款的客户。</p>
        @endif
    </section>

    {{-- ② 关键数字：本月收入 / 本月支出 / 应收总额 / 待办条数 --}}
    <section id="key-numbers" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs text-slate-500 dark:text-slate-400">本月收入</div>
            <div class="mt-1 text-xl font-bold text-emerald-600 dark:text-emerald-400">¥{{ number_format($stats['incomeMonth'], 0) }}</div>
            <div class="mt-1 text-[11px] text-slate-400">本月已记账销售收入</div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs text-slate-500 dark:text-slate-400">本月支出</div>
            <div class="mt-1 text-xl font-bold text-rose-600 dark:text-rose-400">¥{{ number_format($stats['costMonth'], 0) }}</div>
            <div class="mt-1 text-[11px] text-slate-400">本月已记账支出</div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs text-slate-500 dark:text-slate-400">应收总额</div>
            <div class="mt-1 text-xl font-bold text-brand-600 dark:text-brand-400">¥{{ number_format($analytics['arTotal'], 0) }}</div>
            <div class="mt-1 text-[11px] text-slate-400">未结款销售订单合计</div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <div class="text-xs text-slate-500 dark:text-slate-400">待办条数</div>
            <div class="mt-1 text-xl font-bold text-amber-600 dark:text-amber-400">{{ $arTodoCount }} 条</div>
            <div class="mt-1 text-[11px] text-slate-400">有欠款的客户数</div>
        </div>
    </section>

    {{-- ③ 常用入口：5 个高频动作，一点直达 --}}
    <section id="quick-links" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-200">常用入口</h2>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            <a href="{{ route('ledger.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-brand-200 bg-brand-50 px-3 py-3 text-sm font-semibold text-brand-700 transition hover:border-brand-400 dark:border-brand-800 dark:bg-brand-900/20 dark:text-brand-300">＋记一笔支出</a>
            <a href="{{ route('documents.create', 'quotation') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-brand-50 dark:border-slate-600 dark:bg-slate-700/40 dark:text-slate-200">＋新建报价</a>
            <a href="{{ route('customers.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-brand-50 dark:border-slate-600 dark:bg-slate-700/40 dark:text-slate-200">＋新建客户</a>
            <a href="{{ route('files.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-brand-50 dark:border-slate-600 dark:bg-slate-700/40 dark:text-slate-200">＋传资料</a>
            <a href="{{ route('ledger.index') }}#section-stock" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-brand-50 dark:border-slate-600 dark:bg-slate-700/40 dark:text-slate-200">＋查库存</a>
        </div>
    </section>

    {{-- ④ 库存预警：仅展示缺货/偏低项，数据沿用 Dashboard 现有 analytics['inventory']（展示层过滤，零计算改动） --}}
    @php
        $stockWarnings = $analytics['inventory']->filter(fn (array $inv): bool => $inv['level'] !== 'ok')->values();
    @endphp
    <section id="stock-warning" class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
                <flux:icon name="bell-alert" class="h-4 w-4 text-rose-500" />
                库存预警
                @if($stockWarnings->isNotEmpty())
                    <span class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-600 dark:bg-rose-900/20 dark:text-rose-400">{{ $stockWarnings->count() }}</span>
                @endif
            </h2>
            <a href="{{ route('ledger.index') }}#section-stock" class="inline-flex min-h-11 items-center text-xs font-medium text-brand-600 hover:underline dark:text-brand-400">查看库存 →</a>
        </div>

        @if($stockWarnings->isNotEmpty())
            <ul class="mt-3 flex flex-wrap gap-2">
                @foreach($stockWarnings as $inv)
                    <li class="flex items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs {{ $inv['level'] === 'out' ? 'border-rose-200 bg-rose-50 text-rose-600 dark:border-rose-800/40 dark:bg-rose-900/20 dark:text-rose-400' : 'border-amber-200 bg-amber-50 text-amber-600 dark:border-amber-800/40 dark:bg-amber-900/20 dark:text-amber-400' }}">
                        <span class="max-w-32 truncate font-medium" title="{{ $inv['name'] }}">{{ $inv['name'] }}</span>
                        <span class="font-semibold">{{ number_format($inv['qty'], 1) }}{{ $inv['unit'] ? ' ' . $inv['unit'] : '' }}</span>
                        <span class="rounded-full {{ $inv['level'] === 'out' ? 'bg-rose-500' : 'bg-amber-500' }} px-2 py-0.5 text-[11px] font-semibold text-white">{{ $inv['level'] === 'out' ? '缺货' : '偏低' }}</span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-3 text-xs text-slate-400">库存充足，暂无缺货或偏低项目。</p>
        @endif
    </section>

    {{-- ⑤ 经营分析（趋势 · Top5）：原生 details 折叠，默认收起，想看再展开 --}}
    <details id="business-analysis" class="group rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3 rounded-2xl px-5 py-4 text-sm font-semibold text-slate-700 dark:text-slate-200 [&::-webkit-details-marker]:hidden">
            <span>经营分析（趋势 · Top5）</span>
            <span class="text-xs font-normal text-slate-400 group-open:hidden">展开查看</span>
            <span class="hidden text-xs font-normal text-slate-400 group-open:inline">点击收起</span>
        </summary>

        <div class="space-y-4 border-t border-slate-100 p-5 dark:border-slate-700">
            {{-- 近 6 月经营趋势 --}}
            <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                <div class="flex flex-wrap items-center justify-between gap-3">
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

            <div class="grid gap-4 lg:grid-cols-2">
                {{-- 客户贡献度 Top5 --}}
                <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">客户贡献度 · Top 5</h3>
                        <span class="text-xs text-slate-400">合计 ¥{{ number_format($analytics['custTotal'], 0) }}</span>
                    </div>
                    @if ($analytics['topCustomers']->isNotEmpty())
                        <div class="space-y-3">
                            @foreach ($analytics['topCustomers'] as $c)
                                <div>
                                    <div class="flex items-center justify-between text-sm">
                                        <span class="truncate font-medium text-slate-800 dark:text-slate-100" title="{{ $c['name'] }}">{{ $c['name'] }}</span>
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
                </section>

                {{-- 产品收入 Top5 --}}
                <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">产品收入 · Top 5</h3>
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
                                        <div class="truncate text-sm font-medium text-slate-800 dark:text-slate-100" title="{{ $p['name'] }}">{{ $p['name'] }}</div>
                                        <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                                            <div class="h-full rounded-full bg-brand-500" style="width: {{ $pct }}%"></div>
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
                </section>
            </div>
        </div>
    </details>

</div>
