<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * T05 部署配置：trustProxies 在 Tunnel 场景下的行为（https 链接生成，避免重定向死循环）。
 *
 * 根因修复后 bootstrap/app.php 仅在 TRUSTED_PROXIES 环境变量配置时才信任代理（默认不信任）。
 * 本测试不再依赖环境变量，而是用 TrustProxies::at('*') 显式模拟「走 Cloudflare Tunnel」场景，
 * finally 里 flushState() 复位，互不污染、也不依赖 phpunit.xml 注入变量（那会让 419 根因守卫失效）。
 */
class DeploymentConfigTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 核心场景：Cloudflare Tunnel 把请求以 http 转发给 app，但带上 X-Forwarded-Proto: https。
     * 信任代理（TrustProxies::at('*')）生效后，Laravel 生成的跳转地址必须是 https——
     * 否则登录后 redirect 回 http 地址被浏览器拦成混合内容，形成"登录跳回"死循环。
     */
    public function test_trustProxies信任XForwardedProto生成https跳转(): void
    {
        // 显式模拟 Tunnel 场景：信任所有代理（等价于 .env 里 TRUSTED_PROXIES=*），
        // 但不依赖环境变量，避免根因修复把默认改成「不信任」后本用例误红。
        TrustProxies::at('*');

        try {
            Auth::logout();

            $response = $this->withServerVariables([
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'docflow.example.com',
            ])->get('/documents');

            $response->assertRedirect(route('login'));
            $location = (string) $response->headers->get('Location');
            $this->assertStringStartsWith('https://', $location, 'Tunnel 场景跳转地址必须是 https，否则登录重定向死循环');
            $this->assertStringNotContainsString('http://', $location);
        } finally {
            TrustProxies::flushState();
        }
    }

    /**
     * 普通直连（无转发头）不应被影响：跳转仍是 http，本地开发体验不变。
     */
    public function test_无转发头时行为保持直连语义(): void
    {
        Auth::logout();

        $response = $this->get('/documents');

        $response->assertRedirect(route('login'));
        $this->assertStringStartsWith('http://', (string) $response->headers->get('Location'));
    }
}
