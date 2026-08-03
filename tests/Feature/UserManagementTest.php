<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\UserForm;
use App\Livewire\Users;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T03 用户管理（U-03 / U-07）：建号、停用/启用、禁止停用自己、重置密码、权限。
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_管理员可新增用户且新用户可立即登录(): void
    {
        Livewire::test(UserForm::class)
            ->set('name', '张三')
            ->set('email', 'zhangsan@example.com')
            ->set('password', 'secret123')
            ->set('password_confirmation', 'secret123')
            ->call('save')
            ->assertRedirect(route('users.index'));

        $user = User::where('email', 'zhangsan@example.com')->first();
        $this->assertNotNull($user, '新用户应创建成功');
        $this->assertFalse($user->is_admin);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret123', $user->password), '密码应由 hashed cast 自动加密');
        // 初始密码是管理员口头告知的，首登必须强制改密（与 bootstrap 初始管理员一致）
        $this->assertTrue($user->must_change_password, '新建用户应强制首登改密');

        // 日志：user_created，user_name 快照 = 当前管理员
        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_USER_CREATED)->first();
        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->subject_id);
        $this->assertSame('张三', $log->subject_label);
        $this->assertSame(auth()->user()->name, $log->user_name);

        // 新用户可立即登录，但登录成功后会被引导到强制改密页
        Auth::logout();
        Livewire::test(Login::class)
            ->set('email', 'zhangsan@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertRedirect(route('password.change'));
        $this->assertSame('zhangsan@example.com', Auth::user()?->email);
    }

    public function test_非管理员不能访问用户管理与日志页面(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member);

        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('users.create'))->assertForbidden();
        $this->get(route('users.edit', $member->id))->assertForbidden();
        $this->get(route('activity-logs.index'))->assertForbidden();
    }

    public function test_非管理员侧边栏不显示系统管理(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member);

        $this->get('/')->assertOk()
            ->assertDontSee('系统管理')
            ->assertDontSee('用户管理')
            ->assertDontSee('操作日志');
    }

    public function test_管理员侧边栏显示系统管理分组(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('系统管理')
            ->assertSee('用户管理')
            ->assertSee('操作日志');
    }

    public function test_用户列表页可渲染(): void
    {
        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('用户管理')
            ->assertSee('新增用户');
    }

    public function test_停用后该用户无法登录(): void
    {
        $member = User::factory()->create([
            'email' => 'member@example.com',
            'password' => 'secret123',
        ]);

        Livewire::test(Users::class)->call('toggleActive', $member->id);

        $this->assertFalse($member->fresh()->is_active);

        // 停用后无法登录（登录组件凭据里带 is_active=true）
        Auth::logout();
        Livewire::test(Login::class)
            ->set('email', 'member@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertHasErrors('email');
        $this->assertFalse(Auth::check());

        // 日志：user_disabled
        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_USER_DISABLED)->first();
        $this->assertNotNull($log);
        $this->assertSame($member->id, $log->subject_id);
        $this->assertSame($member->name, $log->subject_label);
    }

    public function test_重新启用后该用户可登录(): void
    {
        $member = User::factory()->create([
            'email' => 'member@example.com',
            'password' => 'secret123',
            'is_active' => false,
        ]);

        Livewire::test(Users::class)->call('toggleActive', $member->id);

        $this->assertTrue($member->fresh()->is_active);

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_USER_ENABLED)->first();
        $this->assertNotNull($log);
        $this->assertSame($member->name, $log->subject_label);

        Auth::logout();
        $this->assertTrue(Auth::attempt(['email' => 'member@example.com', 'password' => 'secret123']));
    }

    public function test_停用后在线用户下次请求被踢出(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member);

        // 管理员停用了该账号（模拟另一请求）
        $member->update(['is_active' => false]);

        $this->get('/documents')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertFalse(Auth::check());
    }

    public function test_不能停用自己(): void
    {
        Livewire::test(Users::class)
            ->call('toggleActive', auth()->id())
            ->assertHasErrors('toggle');

        $this->assertTrue(auth()->user()->fresh()->is_active);
    }

    public function test_重置密码后新密码可登录旧密码失效(): void
    {
        $member = User::factory()->create([
            'email' => 'member@example.com',
            'password' => 'oldpass123',
        ]);

        Livewire::test(UserForm::class, ['id' => $member->id])
            ->set('name', $member->name)
            ->set('email', $member->email)
            ->set('password', 'newpass456')
            ->set('password_confirmation', 'newpass456')
            ->call('save')
            ->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check('newpass456', $member->fresh()->password));

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_USER_UPDATED)->first();
        $this->assertNotNull($log);
        $this->assertSame($member->id, $log->subject_id);
        $this->assertSame($member->name, $log->subject_label);

        Auth::logout();
        $this->assertTrue(Auth::attempt(['email' => 'member@example.com', 'password' => 'newpass456']));
        $this->assertFalse(Auth::attempt(['email' => 'member@example.com', 'password' => 'oldpass123']));
    }

    public function test_编辑用户密码留空则不修改密码(): void
    {
        $member = User::factory()->create([
            'email' => 'member@example.com',
            'password' => 'keepme123',
        ]);

        Livewire::test(UserForm::class, ['id' => $member->id])
            ->set('name', '新名字')
            ->set('email', $member->email)
            ->set('password', '')
            ->set('password_confirmation', '')
            ->call('save');

        $fresh = $member->fresh();
        $this->assertSame('新名字', $fresh->name);
        $this->assertTrue(Hash::check('keepme123', $fresh->password), '密码留空不应被改动');
    }
}
