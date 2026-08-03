<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * 账号可用性中间件（合二为一）：
 * 1. 账号被停用 → 注销当前会话并踢回登录页（U-07）；
 * 2. must_change_password → 强制跳转改密页（U-02）。
 *
 * 只挂业务路由组，不挂 password.change / logout，双保险防重定向死循环。
 */
class EnsureAccountUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            // 未登录交给 auth 中间件处理，这里直接放行
            return $next($request);
        }

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => '账号已被停用，请联系管理员',
            ]);
        }

        if ($user->must_change_password && ! $request->routeIs('password.change', 'logout')) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
