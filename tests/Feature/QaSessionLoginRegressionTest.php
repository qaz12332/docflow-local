<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立回归：会话表（sessions）+ 网页登录 + 会话跨请求持久化。
 *
 * 背景：NAS 部署上「点登录 → 页面闪一下 → 表单清空 → 无报错」= 典型 Laravel 419
 * （会话/CSRF 对不上）。本测试直击三条链路：
 *   A 会话表结构与 Laravel 默认一致（迁移补建后可用）；
 *   B 用真实初始管理员凭据能不能真的登进去（含错误密码必须有明确报错）；
 *   C database 会话驱动能否「请求1 写入 → 请求2 读出」跨请求持久化。
 *
 * 注意：phpunit.xml 把 SESSION_DRIVER 固定为 array，会掩盖 database 驱动的真实问题，
 * 因此 C 组测试显式把 session.driver 切回 database，并落到 :memory: sqlite 的 sessions 表上。
 */
class QaSessionLoginRegressionTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_EMAIL = 'admin@u-plating.local';

    private const ADMIN_PASSWORD = 'UPlating@2026';

    /** 切到 database 会话驱动（模拟生产 .env 的 SESSION_DRIVER=database）。 */
    private function useDatabaseSessionDriver(): void
    {
        config([
            'session.driver' => 'database',
            'session.connection' => null,
            'session.table' => 'sessions',
        ]);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');
    }

    /** 用 app:create-initial-admin 造出与生产一致的初始管理员。 */
    private function createInitialAdmin(): User
    {
        Auth::logout();
        User::query()->delete(); // 清掉 TestCase::setUp 自动建的 factory 管理员

        Artisan::call('app:create-initial-admin');

        $admin = User::query()->where('email', self::ADMIN_EMAIL)->first();
        $this->assertNotNull($admin, 'app:create-initial-admin 未创建预期邮箱的管理员');

        return $admin;
    }

    // ───────────────────── A. 会话表本身 ─────────────────────

    public function test_A1_迁移后sessions表存在且结构与laravel默认一致(): void
    {
        $this->assertTrue(Schema::hasTable('sessions'), 'sessions 表不存在');

        foreach (['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'] as $col) {
            $this->assertTrue(
                Schema::hasColumn('sessions', $col),
                "sessions 表缺少列 {$col}"
            );
        }

        // user_id 必须可空（游客会话），否则匿名访问登录页就会写库失败
        DB::table('sessions')->insert([
            'id' => 'qa-guest-session',
            'user_id' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'qa',
            'payload' => base64_encode(serialize([])),
            'last_activity' => time(),
        ]);
        $this->assertDatabaseHas('sessions', ['id' => 'qa-guest-session', 'user_id' => null]);
    }

    // ───────────────────── B. 登录端到端 ─────────────────────

    public function test_B1_初始管理员凭据可通过认证层(): void
    {
        $this->createInitialAdmin();
        Auth::logout();

        $this->assertTrue(
            Auth::attempt([
                'email' => self::ADMIN_EMAIL,
                'password' => self::ADMIN_PASSWORD,
                'is_active' => true,
            ]),
            'Auth::attempt 用初始管理员凭据认证失败'
        );
    }

    public function test_B2_正确账号登录成功并跳转强制改密页(): void
    {
        $admin = $this->createInitialAdmin();
        $this->assertTrue((bool) $admin->must_change_password, '初始管理员应为强制改密状态');

        Livewire::test(Login::class)
            ->set('email', self::ADMIN_EMAIL)
            ->set('password', self::ADMIN_PASSWORD)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('password.change'));

        $this->assertTrue(Auth::check(), '登录后 Auth::check() 应为 true');
        $this->assertSame($admin->id, Auth::id());
    }

    public function test_B3_错误密码必须给出明确错误而不是静默(): void
    {
        $this->createInitialAdmin();

        Livewire::test(Login::class)
            ->set('email', self::ADMIN_EMAIL)
            ->set('password', 'wrong-password')
            ->call('submit')
            ->assertHasErrors('email');

        $this->assertFalse(Auth::check(), '错误密码不应登录成功');
    }

    public function test_B4_登录页可匿名访问且下发会话cookie(): void
    {
        $this->useDatabaseSessionDriver();
        Auth::logout();

        $resp = $this->get('/login');
        $resp->assertOk();

        $cookieName = config('session.cookie');
        $sessionCookie = null;
        foreach ($resp->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $cookieName) {
                $sessionCookie = $cookie;
            }
        }

        $this->assertNotNull(
            $sessionCookie,
            "响应未下发会话 cookie [{$cookieName}]，浏览器将无法保持会话 → 必然 419"
        );

        // 关键：局域网 http://NAS的IP:8080 访问时，secure 必须为 false，
        // 否则浏览器根本不会存这个 cookie → 每次请求都是新会话 → CSRF 对不上 → 419。
        $this->assertFalse(
            $sessionCookie->isSecure(),
            '会话 cookie 被标记为 Secure，纯 http 局域网访问下浏览器不会保存 → 419'
        );
        $this->assertTrue($sessionCookie->isHttpOnly(), '会话 cookie 应为 HttpOnly');

        // CSRF token 必须出现在页面里（Livewire 依赖它）
        $this->assertNotEmpty(csrf_token(), 'csrf_token() 为空');
        $resp->assertSee(csrf_token(), false);
    }

    // ───────────────────── C. 会话跨请求持久化（419 根因） ─────────────────────

    public function test_C1_database驱动下会话数据真的落库(): void
    {
        $this->useDatabaseSessionDriver();
        Auth::logout(); // TestCase::setUp 会自动登录，/login 对已登录用户是 302

        $this->get('/login')->assertOk();

        session()->put('_qa_probe', 'alive');
        session()->save();
        $sid = session()->getId();

        $this->assertDatabaseHas('sessions', ['id' => $sid]);
    }

    public function test_C2_请求1写入后请求2用同一会话id能读回(): void
    {
        $this->useDatabaseSessionDriver();

        Auth::logout();

        // ── 请求 1：写入并落库 ──
        $this->get('/login')->assertOk();
        session()->put('_qa_probe', 'alive');
        session()->save();
        $sid = session()->getId();

        // ── 请求 2：全新 Store + 全新 handler（等价于新的一次 HTTP 请求）──
        $handler = new DatabaseSessionHandler(
            DB::connection(),
            'sessions',
            (int) config('session.lifetime'),
            $this->app
        );
        $store2 = new Store(config('session.cookie'), $handler, $sid);
        $store2->start();

        $this->assertSame(
            'alive',
            $store2->get('_qa_probe'),
            '同一 session id 在新请求中读不回数据 → 会话无法跨请求持久化，这正是 419 的根因'
        );
    }

    public function test_C3_withSession写入的值在后续请求可读(): void
    {
        $this->useDatabaseSessionDriver();
        Auth::logout();

        $this->withSession(['_qa_probe' => 'alive'])
            ->get('/login')
            ->assertSessionHas('_qa_probe', 'alive');
    }

    public function test_C4_登录后会话记录带上user_id(): void
    {
        $this->useDatabaseSessionDriver();
        $admin = $this->createInitialAdmin();

        $this->get('/login')->assertOk();

        Livewire::test(Login::class)
            ->set('email', self::ADMIN_EMAIL)
            ->set('password', self::ADMIN_PASSWORD)
            ->call('submit')
            ->assertHasNoErrors();

        session()->save();

        $this->assertDatabaseHas('sessions', [
            'id' => session()->getId(),
            'user_id' => $admin->id,
        ]);
    }

    /**
     * 根因反证：sessions 表缺失时，database 驱动到底表现成什么？
     * 这决定了「419 静默刷新」是否真的由缺表引起。
     */
    public function test_C5_根因反证_缺sessions表时database驱动的真实表现(): void
    {
        $this->useDatabaseSessionDriver();
        Auth::logout();
        Schema::drop('sessions');
        $this->assertFalse(Schema::hasTable('sessions'));

        $thrown = null;
        try {
            $this->withoutExceptionHandling()->get('/login');
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, '缺 sessions 表时请求竟然没有抛异常，需人工复核');
        $this->assertStringContainsString(
            'sessions',
            $thrown->getMessage(),
            '异常信息未提到 sessions 表：'.$thrown->getMessage()
        );

        // 记录真实表现，供报告引用
        fwrite(STDERR, "\n[QA-C5] 缺表时异常类型: ".get_class($thrown)
            ."\n[QA-C5] 异常信息: ".substr($thrown->getMessage(), 0, 200)."\n");
    }

    /**
     * D 组（第二轮新增）：419 真凶的定点回归守卫。
     *
     * 旧代码 bootstrap/app.php 里 trustProxies(at: '*') 无条件信任代理，用户走
     * http://NAS的IP:8080 直连但绿联反代 / cloudflared 带了 X-Forwarded-Proto: https，
     * Laravel 就把请求判成 https（Request::isSecure() === true）→ Symfony 在
     * Response::prepare() 里对 secure=null 的 cookie 调 setSecureDefault(true)
     * → 会话 cookie 被打 Secure → 浏览器在 http 页面拒绝保存 → 419。
     *
     * 注意 test_B4 没有带 X-Forwarded-Proto，所以它在修复前也是绿的、抓不到这个 bug。
     * 本用例补上那个缺失的维度：只有 TRUSTED_PROXIES 未设时不信任代理头，这里才会绿。
     */
    public function test_D1_带XForwardedProto的http请求会话cookie不得被标记为Secure(): void
    {
        $this->useDatabaseSessionDriver();
        Auth::logout();

        // 未设 TRUSTED_PROXIES 是本用例成立的前提（与 deploy/.env.example 默认值一致）
        $this->assertEmpty(
            env('TRUSTED_PROXIES'),
            '测试环境意外设置了 TRUSTED_PROXIES，本用例前提不成立'
        );

        $resp = $this->withServerVariables([
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '10.0.0.9',
        ])->get('/login');

        $resp->assertOk();

        $cookieName = config('session.cookie');
        $sessionCookie = null;
        foreach ($resp->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $cookieName) {
                $sessionCookie = $cookie;
            }
        }

        $this->assertNotNull($sessionCookie, "响应未下发会话 cookie [{$cookieName}]");
        $this->assertFalse(
            $sessionCookie->isSecure(),
            '带 X-Forwarded-Proto: https 的 http 请求，会话 cookie 仍被标 Secure '
            .'→ 说明代理头被无条件信任（trustProxies 回归），局域网 http 直连会吃 419'
        );
    }

    /**
     * D 组：反证——一旦信任了代理，同样的请求就会把 cookie 标成 Secure。
     * 用来证明 D1 的绿不是"测了个恒真断言"，而是真的由信任代理与否驱动。
     */
    public function test_D2_反证_信任代理后同样请求会把会话cookie标成Secure(): void
    {
        $this->useDatabaseSessionDriver();
        Auth::logout();

        // 用框架自己的入口把代理设为可信，等价于旧代码 trustProxies(at: '*')。
        // 注意：不能用 Request::setTrustedProxies()——TrustProxies::handle() 每次请求
        // 开头都会 setTrustedProxies([], ...) 把它清掉，只有静态 at() 会被 proxies() 读到。
        \Illuminate\Http\Middleware\TrustProxies::at('*');

        try {
            $resp = $this->withServerVariables([
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_FOR' => '10.0.0.9',
                'REMOTE_ADDR' => '10.0.0.1',
            ])->get('/login');

            $cookieName = config('session.cookie');
            $sessionCookie = null;
            foreach ($resp->headers->getCookies() as $cookie) {
                if ($cookie->getName() === $cookieName) {
                    $sessionCookie = $cookie;
                }
            }

            $this->assertNotNull($sessionCookie, "响应未下发会话 cookie [{$cookieName}]");
            $this->assertTrue(
                $sessionCookie->isSecure(),
                '信任代理后 cookie 竟然没被标 Secure，说明本反证用例的机制假设有误，需人工复核'
            );

            fwrite(STDERR, "\n[QA-D2] 反证成立：信任代理 + X-Forwarded-Proto: https"
                ." → 会话 cookie secure=true（这正是 419 的成因）\n");
        } finally {
            // 复位，避免污染同进程内后续用例
            \Illuminate\Http\Middleware\TrustProxies::flushState();
            \Illuminate\Http\Request::setTrustedProxies([], 0);
        }
    }
}
