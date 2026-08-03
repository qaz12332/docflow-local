<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordChange;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T02 认证与访问控制：登录/登出/停用拦截/强制改密/初始管理员命令。
 */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_未登录访问业务页面302到登录页(): void
    {
        Auth::logout();

        $this->get('/')->assertRedirect(route('login'));
        $this->get('/documents')->assertRedirect(route('login'));
        $this->get('/customers')->assertRedirect(route('login'));
    }

    public function test_登录页可访问(): void
    {
        Auth::logout();

        $this->get('/login')->assertOk()->assertSee('优镀文件管理系统');
    }

    public function test_已登录访问登录页会跳转首页(): void
    {
        $this->get('/login')->assertRedirect('/');
    }

    public function test_登录成功写入日志并更新最后登录时间(): void
    {
        $user = User::factory()->create([
            'email' => 'boss@example.com',
            'password' => 'secret123',
            'must_change_password' => false,
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'boss@example.com')
            ->set('password', 'secret123')
            ->set('remember', true)
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        $this->assertTrue(Auth::check());
        $this->assertSame($user->id, Auth::id());
        $this->assertNotNull($user->fresh()->last_login_at);

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_LOGIN)->first();
        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($user->name, $log->user_name);
        $this->assertSame('user', $log->subject_type);
        $this->assertSame($user->name, $log->subject_label);
    }

    public function test_登录密码错误不通过并写失败日志(): void
    {
        User::factory()->create([
            'email' => 'boss@example.com',
            'password' => 'correct-password-123',
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'boss@example.com')
            ->set('password', 'wrong-password')
            ->call('submit')
            ->assertHasErrors('email');

        $this->assertFalse(Auth::check());

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_LOGIN_FAILED)->first();
        $this->assertNotNull($log);
        $this->assertNull($log->user_id);
        $this->assertSame('boss@example.com', $log->subject_label);
    }

    public function test_停用账号不能登录(): void
    {
        User::factory()->create([
            'email' => 'disabled@example.com',
            'password' => 'secret123',
            'is_active' => false,
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'disabled@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertHasErrors('email');

        $this->assertFalse(Auth::check());
    }

    public function test_强制改密用户登录后跳转改密页(): void
    {
        User::factory()->create([
            'email' => 'newbie@example.com',
            'password' => 'secret123',
            'must_change_password' => true,
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'newbie@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertRedirect(route('password.change'));

        $this->assertSame('newbie@example.com', Auth::user()->email);
    }

    public function test_在线期间被停用则下一请求被踢出(): void
    {
        auth()->user()->update(['is_active' => false]);

        $this->get('/documents')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertFalse(Auth::check());
    }

    public function test_must_change_password用户访问业务页被拦截跳改密(): void
    {
        auth()->user()->update(['must_change_password' => true]);

        $this->get('/documents')->assertRedirect(route('password.change'));
    }

    public function test_must_change_password用户可访问改密页(): void
    {
        auth()->user()->update(['must_change_password' => true]);

        $this->get(route('password.change'))->assertOk();
    }

    public function test_改密成功后must_change_password复位并跳转首页(): void
    {
        $user = auth()->user();
        $user->update(['must_change_password' => true]);

        Livewire::test(PasswordChange::class)
            ->set('current_password', 'password') // 工厂默认密码
            ->set('password', 'newpassword123')
            ->set('password_confirmation', 'newpassword123')
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        $fresh = $user->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('newpassword123', $fresh->password));

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_PASSWORD_CHANGED)->first();
        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_改密旧密码错误不通过(): void
    {
        auth()->user()->update(['must_change_password' => true]);

        Livewire::test(PasswordChange::class)
            ->set('current_password', 'wrong-old-password')
            ->set('password', 'newpassword123')
            ->set('password_confirmation', 'newpassword123')
            ->call('submit')
            ->assertHasErrors('current_password');

        $this->assertTrue(auth()->user()->fresh()->must_change_password);
    }

    public function test_登出写日志并跳转登录页(): void
    {
        $user = auth()->user();

        $this->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertFalse(Auth::check());

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_LOGOUT)->first();
        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($user->name, $log->user_name);
    }

    public function test_健康检查up保持公开(): void
    {
        Auth::logout();

        $this->get('/up')->assertOk();
    }

    public function test_创建初始管理员命令幂等(): void
    {
        // TestCase::setUp 已造了一个默认管理员，先清空以验证「users 为空才创建」分支
        User::query()->delete();

        $this->artisan('app:create-initial-admin')->assertSuccessful();
        $this->assertSame(1, User::count());

        $admin = User::first();
        $this->assertSame('admin@u-plating.local', $admin->email);
        $this->assertTrue($admin->is_admin);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->must_change_password);

        // 再次运行应跳过（幂等）
        $this->artisan('app:create-initial-admin')->assertSuccessful();
        $this->assertSame(1, User::count());
    }

    public function test_已有管理员时创建初始管理员命令跳过(): void
    {
        $this->artisan('app:create-initial-admin')->assertSuccessful();

        // 默认 setUp 已有一个管理员 + 命令应跳过（幂等），不再重复建
        $this->assertSame(1, User::count());
        $this->assertSame(1, User::query()->where('is_admin', true)->count());
    }

    public function test_只有普通用户无管理员时补建初始管理员(): void
    {
        // 清掉 setUp 的默认管理员，只留一个普通用户（模拟库里只有业务账号、无管理员）
        User::query()->delete();
        User::factory()->create([
            'email' => 'staff@example.com',
            'password' => 'secret123',
            'is_admin' => false,
        ]);

        $this->artisan('app:create-initial-admin')->assertSuccessful();
        $this->assertSame(2, User::count());

        $admin = User::query()->where('is_admin', true)->first();
        $this->assertNotNull($admin);
        $this->assertSame('admin@u-plating.local', $admin->email);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->must_change_password);
        $this->assertNotSame('staff@example.com', $admin->email);

        // 再跑一次仍应跳过（已有管理员，幂等）
        $this->artisan('app:create-initial-admin')->assertSuccessful();
        $this->assertSame(2, User::count());
    }
}
