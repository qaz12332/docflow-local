{{-- v4.0.0 手机首页：数据由 Mobile\Home 复用 Dashboard::render() 透传，视图只做轻量入口 --}}
<div class="mobile-home space-y-5">
    <section class="rounded-2xl bg-gradient-to-br from-brand-600 via-brand-700 to-brand-900 px-5 py-5 text-white shadow-lg shadow-brand-900/20">
        <p class="text-sm font-medium text-brand-100">{{ \App\Support\CompanyBrand::appName() }} · 手机版</p>
        <h2 class="mt-1 text-xl font-bold tracking-tight">高频业务，随手就办</h2>
        <p class="mt-1 text-sm text-brand-100/90">{{ now()->format('Y-m-d') }} · v{{ config('version.app') }}</p>
    </section>

    {{-- 今日待办：沿用 Dashboard 已有待办数，不新增查询 --}}
    <a href="{{ route('dashboard') }}?desktop=1#today-todo"
       class="flex min-h-14 items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <flux:icon name="bell" class="h-6 w-6 shrink-0 text-brand-600 dark:text-brand-400" />
        <span class="min-w-0 flex-1 truncate text-base font-medium text-slate-800 dark:text-slate-100">
            @if (($arTodoCount ?? 0) > 0)
                今日待办 · {{ $arTodoCount }} 位客户待催款
            @else
                今日待办 · 暂无待催款客户
            @endif
        </span>
        <span class="shrink-0 text-base text-slate-400">›</span>
    </a>

    <section>
        <h2 class="mb-3 text-base font-semibold text-slate-900 dark:text-white">常用入口</h2>
        <div class="grid grid-cols-2 gap-3">
            <a href="{{ route('mobile.ledger') }}#section-expense"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="currency-dollar" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">记一笔支出</span>
            </a>
            <a href="{{ route('mobile.documents') }}"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="document-plus" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">新建单据</span>
            </a>
            <a href="{{ route('mobile.products') }}"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="tag" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">查产品</span>
            </a>
            <a href="{{ route('mobile.customers') }}"
               class="mobile-entry flex min-h-20 flex-col justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <flux:icon name="user-group" class="h-6 w-6 text-brand-600 dark:text-brand-400" />
                <span class="text-base font-semibold text-slate-900 dark:text-white">查客户</span>
            </a>
        </div>
    </section>

    <p class="text-center text-sm text-slate-400 dark:text-slate-500">非高频功能请使用「电脑版」入口</p>
</div>
