<!DOCTYPE html>
<html lang="zh-CN" class="">
<head>
    <meta charset="utf-8">
    {{-- viewport-fit=cover 让 env(safe-area-inset-*) 在 iOS 生效，配合登录容器安全区 padding --}}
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

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
    @livewireStyles
</head>

<body class="min-h-screen bg-slate-50 text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-200">

    {{-- v3.2.0：登录页同样避开灵动岛 / Home Indicator / 横屏左右安全区 --}}
    <div class="flex min-h-screen items-center justify-center py-12 pl-[calc(1rem+env(safe-area-inset-left))] pr-[calc(1rem+env(safe-area-inset-right))] pt-[calc(3rem+env(safe-area-inset-top))] pb-[calc(3rem+env(safe-area-inset-bottom))]">
        <div class="w-full max-w-md">
            {{ $slot }}
        </div>
    </div>

    @livewireScripts
    @fluxScripts
</body>
</html>
