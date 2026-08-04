<?php

use App\Http\Middleware\EnsureAccountUsable;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // v1.1.0：账号可用性中间件别名（停用踢出 + 强制改密拦截）
        $middleware->alias([
            'account.usable' => EnsureAccountUsable::class,
        ]);

        // v1.1.0：未登录访问业务路由统一 302 到 /login
        $middleware->redirectGuestsTo(fn () => route('login'));

        // 信任代理：仅在显式配置 TRUSTED_PROXIES 时才信任（Cloudflare Tunnel / 反向代理场景）。
        // 没配置时一律不信任代理头，避免纯局域网 http 直连时被 X-Forwarded-Proto: https 误判为
        // https → 会话 cookie 被打上 Secure → 浏览器在 http 页面拒绝保存 → 登录 419 / 会话丢失。
        // 信任代理的代价：X-Forwarded-Proto 会被采信；只有走 Tunnel(https) 才需要设 TRUSTED_PROXIES=*。
        $trusted = env('TRUSTED_PROXIES');
        if ($trusted) {
            $middleware->trustProxies(at: $trusted);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
