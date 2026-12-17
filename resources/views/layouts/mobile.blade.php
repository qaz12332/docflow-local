<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    {{-- viewport-fit=cover：iPhone 16 Pro 灵动岛 / Home Indicator 安全区生效 --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="{{ \App\Support\CompanyBrand::appName() }} 手机版 — 高频业务随手办理">
    <title>@yield('title', $title ?? (\App\Support\CompanyBrand::appName() . ' 手机版'))</title>

    {{-- 防闪烁：首屏前应用主题（与桌面布局一致，不引入新依赖） --}}
    <script>
        (function () {
            var t = localStorage.getItem('flux.appearance') || 'system';
            var dark = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
    @livewireStyles
</head>

<body class="mobile-shell min-h-screen bg-slate-50 text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-200">
    {{-- v5.0.0：手机端同样提示首次完善公司信息 --}}
    @include('partials.company-setup-prompt')

    <div class="flex min-h-screen flex-col">
        {{-- 顶部简洁标题栏：无侧边栏；安全区避开灵动岛 --}}
        <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 pt-[env(safe-area-inset-top)] backdrop-blur-xl dark:border-slate-800 dark:bg-slate-900/90">
            <div class="flex min-h-14 items-center gap-3 pl-[calc(1rem+env(safe-area-inset-left))] pr-[calc(1rem+env(safe-area-inset-right))]">
                <a href="{{ route('mobile.home') }}"
                   class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl bg-brand-600 text-base font-black text-white">
                    D
                </a>
                <h1 class="min-w-0 flex-1 truncate text-base font-semibold text-slate-900 dark:text-white">@yield('header', $title ?? \App\Support\CompanyBrand::appName())</h1>
                {{-- 防误跳出口：带 desktop=1，桌面首页 JS 见到该参数不再跳转 --}}
                <a href="{{ route('dashboard') }}?desktop=1"
                   class="inline-flex min-h-11 items-center rounded-lg px-2 text-base font-medium text-brand-600 dark:text-brand-400">电脑版</a>
            </div>
        </header>

        {{-- 内容：底部留白避开 Tab 栏 + Home Indicator --}}
        <main class="mobile-main flex-1 pl-[calc(1rem+env(safe-area-inset-left))] pr-[calc(1rem+env(safe-area-inset-right))] pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))]">
            {{-- 同时支持 Livewire 整页组件的 slot 与普通 Blade 页面的 content 区块 --}}
            {{ $slot ?? '' }}
            @yield('content')
        </main>

        {{-- 底部 Tab：5 个高频入口（v5.1.0 R2 加首页），触控区 ≥44px，字号 ≥16px --}}
        <nav aria-label="手机底部导航"
             class="mobile-tabbar fixed inset-x-0 bottom-0 z-50 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
            <div class="grid grid-cols-5">
                <a href="{{ route('mobile.home') }}"
                   class="mobile-tab inline-flex min-h-11 flex-col items-center justify-center gap-0.5 py-2 text-base font-medium {{ request()->routeIs('mobile.home') ? 'mobile-tab-active text-brand-600 dark:text-brand-400' : 'text-slate-500 dark:text-slate-400' }}">
                    <flux:icon name="home" class="h-6 w-6" />
                    <span>首页</span>
                </a>
                <a href="{{ route('mobile.ledger') }}"
                   class="mobile-tab inline-flex min-h-11 flex-col items-center justify-center gap-0.5 py-2 text-base font-medium {{ request()->routeIs('mobile.ledger') ? 'mobile-tab-active text-brand-600 dark:text-brand-400' : 'text-slate-500 dark:text-slate-400' }}">
                    <flux:icon name="chart-pie" class="h-6 w-6" />
                    <span>记账</span>
                </a>
                <a href="{{ route('mobile.documents') }}"
                   class="mobile-tab inline-flex min-h-11 flex-col items-center justify-center gap-0.5 py-2 text-base font-medium {{ request()->routeIs('mobile.documents*') ? 'mobile-tab-active text-brand-600 dark:text-brand-400' : 'text-slate-500 dark:text-slate-400' }}">
                    <flux:icon name="document-plus" class="h-6 w-6" />
                    <span>开单</span>
                </a>
                <a href="{{ route('mobile.products') }}"
                   class="mobile-tab inline-flex min-h-11 flex-col items-center justify-center gap-0.5 py-2 text-base font-medium {{ request()->routeIs('mobile.products') ? 'mobile-tab-active text-brand-600 dark:text-brand-400' : 'text-slate-500 dark:text-slate-400' }}">
                    <flux:icon name="tag" class="h-6 w-6" />
                    <span>产品</span>
                </a>
                <a href="{{ route('mobile.customers') }}"
                   class="mobile-tab inline-flex min-h-11 flex-col items-center justify-center gap-0.5 py-2 text-base font-medium {{ request()->routeIs('mobile.customers') ? 'mobile-tab-active text-brand-600 dark:text-brand-400' : 'text-slate-500 dark:text-slate-400' }}">
                    <flux:icon name="user-group" class="h-6 w-6" />
                    <span>客户</span>
                </a>
            </div>
        </nav>
    </div>

    @livewireScripts
    @fluxScripts
</body>
</html>
