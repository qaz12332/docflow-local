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

        // v1.1.0（T05）：Cloudflare Tunnel 场景必须信任代理，否则 X-Forwarded-Proto: https
        // 被忽略 → 生成 http 链接 → 登录后重定向死循环 / 混合内容。
        // 生产部署时配合 .env 的 TRUSTED_PROXIES=* 与 APP_URL=https://域名。
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
