<!DOCTYPE html>
<html lang="zh-CN" class="">
<head>
    <meta charset="utf-8">
    {{-- viewport-fit=cover 让 env(safe-area-inset-*) 在 iOS 生效，配合各处安全区 padding 避开灵动岛/Home Indicator --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="{{ \App\Support\CompanyBrand::appName() }} — 自动化文件生成与业务管理">
    <title>@yield('title', \App\Support\CompanyBrand::appName())</title>

    {{-- 防闪烁：在首屏绘制前应用主题 --}}
    <script>
        (function () {
            var t = localStorage.getItem('flux.appearance') || 'system';
            var dark = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        })();
    </script>

    {{-- v4.0.0：手机首次进「电脑首页」自动切到专属 /m；只跳首页一次，不劫持其它页面 --}}
    <script>
        (function () {
            try {
                var flag = 'docflow.mobile.redirected';
                var skip = location.search.indexOf('desktop=1') !== -1
                    || sessionStorage.getItem(flag) === '1';
                if (window.innerWidth <= 768 && location.pathname === '/' && !skip) {
                    sessionStorage.setItem(flag, '1');
                    location.replace('/m');
                }
            } catch (e) {
                // 隐私模式下 sessionStorage 不可用时静默跳过，绝不影响电脑端
            }
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
    @livewireStyles
</head>

<body class="min-h-screen bg-slate-50 text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-200"
      x-data="{ sidebarOpen: false }"
      :class="sidebarOpen ? 'overflow-hidden' : ''">

    {{-- v5.0.0：首次登录引导（无公司名时显示，填了公司名后自动消失） --}}
    @include('partials.company-setup-prompt')

    <div class="flex min-h-screen">

        {{-- 侧边栏 --}}
        <aside class="fixed inset-y-0 left-0 z-50 w-72 transform border-r border-slate-200 bg-white/80 backdrop-blur-xl transition-transform duration-300 dark:border-slate-800 dark:bg-slate-900/80
                    md:static md:translate-x-0"
               :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            {{-- v3.2.0：侧边抽屉避开灵动岛 / 底部 Home Indicator 安全区 --}}
            <div class="flex h-full flex-col pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)] pl-[env(safe-area-inset-left)]">
                {{-- 品牌区 --}}
                <div class="flex items-center gap-3 px-6 py-5">
                    <div class="flex h-11 w-11 items-center justify-center overflow-hidden rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 shadow-lg shadow-brand-600/30">
                        @if (file_exists(public_path('storage/brand/logo.png')))
                            <img src="{{ asset('storage/brand/logo.png') }}" alt="LOGO" class="h-9 w-9 object-contain">
                        @else
                            <span class="text-lg font-black text-white">D</span>
                        @endif
                    </div>
                    <div class="leading-tight">
                        <div class="text-[15px] font-bold text-slate-900 dark:text-white">{{ \App\Support\CompanyBrand::appName() }}</div>
                        <div class="text-xs font-medium tracking-wider text-brand-600 dark:text-brand-400">DOCFLOW</div>
                    </div>
                </div>

                <div class="mx-4 border-t border-slate-100 dark:border-slate-800"></div>

                {{-- 导航 --}}
                <nav class="flex-1 space-y-1 overflow-y-auto px-4 py-4">
                    @php
                        // 导航按业务流分组：主线（获客→出单→履约）在前，辅助管理（配置/归档）在后
                        $navGroups = [
                            'top' => [
                                ['name' => 'dashboard', 'label' => '概览', 'icon' => 'squares-2x2', 'route' => 'dashboard'],
                            ],
                            '业务主线' => [
                                ['name' => 'customers', 'label' => '客户管理', 'icon' => 'user-group', 'route' => 'customers.index', 'active' => 'customers.*'],
                                ['name' => 'documents', 'label' => '单据生成', 'icon' => 'document-plus', 'route' => 'documents.index', 'active' => 'documents.*'],
                                ['name' => 'orders', 'label' => '订单跟进', 'icon' => 'queue-list', 'route' => 'orders.index', 'active' => 'orders.*'],
                            ],
                            '辅助管理' => [
                                ['name' => 'products', 'label' => '产品库', 'icon' => 'tag', 'route' => 'products.index', 'active' => 'products.*'],
                                ['name' => 'ledger', 'label' => '记账管理', 'icon' => 'chart-pie', 'route' => 'ledger.index', 'active' => 'ledger.*'],
                                ['name' => 'financial-report', 'label' => '财务报表', 'icon' => 'banknotes', 'route' => 'reports.financial', 'active' => 'reports.financial*'],
                                ['name' => 'files', 'label' => '附件与资料', 'icon' => 'folder-open', 'route' => 'files.index', 'active' => 'files.*'],
                            ],
                        ];

                        // 「系统管理」仅管理员可见（页面本身 mount 会 403，导航一并隐藏）
                        if (auth()->user()?->is_admin) {
                            $navGroups['系统管理'] = [
                                ['name' => 'users', 'label' => '用户管理', 'icon' => 'users', 'route' => 'users.index', 'active' => 'users.*'],
                                ['name' => 'activity-logs', 'label' => '操作日志', 'icon' => 'document-text', 'route' => 'activity-logs.index', 'active' => 'activity-logs.*'],
                                ['name' => 'backups', 'label' => '备份管理', 'icon' => 'archive-box', 'route' => 'backups.index', 'active' => 'backups.*'],
                            ];
                        }
                    @endphp

                    @foreach ($navGroups as $groupLabel => $items)
                        @if ($groupLabel !== 'top')
                            <div class="my-2 border-t border-slate-100 dark:border-slate-800"></div>
                            <div class="px-3 pb-1 pt-1 text-[11px] font-semibold tracking-wider text-slate-400 dark:text-slate-500">{{ $groupLabel }}</div>
                        @endif
                        @foreach ($items as $item)
                            @php $active = request()->routeIs($item['active'] ?? $item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="group flex min-h-11 items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-all duration-200
                                      {{ $active
                                          ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30'
                                          : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                                <flux:icon name="{{ $item['icon'] }}" class="h-5 w-5" />
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    @endforeach
                </nav>

                {{-- 设置 / 底部 --}}
                <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-800">
                    @php $settingsActive = request()->routeIs('settings.*'); @endphp
                    <a href="{{ route('settings.index') }}"
                       class="flex min-h-11 items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-all duration-200
                              {{ $settingsActive ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                        <flux:icon name="cog-6-tooth" class="h-5 w-5" />
                        <span>系统设置</span>
                    </a>
                </div>

                {{-- 版本号（每次修改递增，config/version.php） --}}
                <div class="px-4 pb-4 pt-1 text-center text-[11px] font-medium tracking-wide text-slate-400 dark:text-slate-600">
                    v{{ config('version.app') }}
                    <span class="opacity-70">·</span>
                    <span class="opacity-70">{{ config('version.released_at') }}</span>
                </div>
            </div>
        </aside>

        {{-- 移动端遮罩 --}}
        <div x-show="sidebarOpen" x-transition.opacity
             @click="sidebarOpen = false"
             class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-sm md:hidden"></div>

        {{-- 主区域 --}}
        <div class="flex min-w-0 flex-1 flex-col">
            {{-- 顶栏：v3.2.0 手机端允许换行，并避开灵动岛 / 刘海安全区 --}}
            <header class="sticky top-0 z-30 flex h-auto min-h-16 flex-wrap items-center gap-x-3 gap-y-1 border-b border-slate-200 bg-white/70 py-1 pl-[calc(1rem+env(safe-area-inset-left))] pr-[calc(1rem+env(safe-area-inset-right))] pt-[env(safe-area-inset-top)] backdrop-blur-xl sm:pl-[calc(1.5rem+env(safe-area-inset-left))] sm:pr-[calc(1.5rem+env(safe-area-inset-right))] md:h-16 md:flex-nowrap md:gap-4 md:py-0 dark:border-slate-800 dark:bg-slate-900/70">
                {{-- 汉堡按钮：手机保持 44×44 触控区 --}}
                <button @click="sidebarOpen = true" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 md:hidden">
                    <flux:icon name="bars-3" class="h-6 w-6" />
                </button>

                <h1 class="min-w-0 truncate text-base font-semibold text-slate-900 dark:text-white">@yield('header', '概览')</h1>

                <div class="ml-auto flex items-center gap-2">
                    {{-- 主题切换 --}}
                    <div x-data="{
                            theme: localStorage.getItem('flux.appearance') || 'system',
                            set(v) {
                                this.theme = v;
                                localStorage.setItem('flux.appearance', v);
                                applyTheme(v);
                            }
                        }"
                         class="flex items-center rounded-xl bg-slate-100 p-0.5 dark:bg-slate-800 md:p-1">
                        <button @click="set('light')" title="浅色"
                                class="flex h-11 w-11 items-center justify-center rounded-lg transition-all duration-200 md:h-8 md:w-8"
                                :class="theme === 'light' ? 'bg-white text-brand-600 shadow-sm dark:bg-slate-700 dark:text-brand-400' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'">
                            <flux:icon name="sun" class="h-4 w-4" />
                        </button>
                        <button @click="set('dark')" title="深色"
                                class="flex h-11 w-11 items-center justify-center rounded-lg transition-all duration-200 md:h-8 md:w-8"
                                :class="theme === 'dark' ? 'bg-white text-brand-600 shadow-sm dark:bg-slate-700 dark:text-brand-400' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'">
                            <flux:icon name="moon" class="h-4 w-4" />
                        </button>
                        <button @click="set('system')" title="跟随系统"
                                class="flex h-11 w-11 items-center justify-center rounded-lg transition-all duration-200 md:h-8 md:w-8"
                                :class="theme === 'system' ? 'bg-white text-brand-600 shadow-sm dark:bg-slate-700 dark:text-brand-400' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'">
                            <flux:icon name="computer-desktop" class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="ml-1 flex items-center gap-2 rounded-xl bg-slate-100 px-3 py-1.5 dark:bg-slate-800">
                        <flux:icon name="user-circle" class="h-6 w-6 text-slate-400" />
                        <span class="hidden max-w-28 truncate text-sm font-medium text-slate-700 sm:inline dark:text-slate-300">{{ auth()->user()?->name }}</span>
                        <form method="POST" action="{{ route('logout') }}" class="ml-1">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 items-center px-1 text-xs font-medium text-slate-400 transition hover:text-red-500 md:min-h-0 dark:text-slate-500 dark:hover:text-red-400">退出</button>
                        </form>
                    </div>
                </div>
            </header>

            {{-- 内容：底部避开 iPhone Home Indicator，左右避开横屏安全区 --}}
            <main class="flex-1 py-6 pl-[calc(1rem+env(safe-area-inset-left))] pr-[calc(1rem+env(safe-area-inset-right))] pt-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] sm:pl-[calc(1.5rem+env(safe-area-inset-left))] sm:pr-[calc(1.5rem+env(safe-area-inset-right))] lg:pl-[calc(2rem+env(safe-area-inset-left))] lg:pr-[calc(2rem+env(safe-area-inset-right))]">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
    @fluxScripts

    <script>
        function applyTheme(t) {
            var dark = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
            if (t === 'system') {
                window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
                    if ((localStorage.getItem('flux.appearance') || 'system') === 'system') {
                        document.documentElement.classList.toggle('dark', e.matches);
                    }
                });
            }
        }
        // 系统主题变化时同步
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
            if ((localStorage.getItem('flux.appearance') || 'system') === 'system') {
                document.documentElement.classList.toggle('dark', e.matches);
            }
        });
    </script>
</body>
</html>
