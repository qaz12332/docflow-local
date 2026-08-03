<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordChange;
use App\Livewire\CustomerForm;
use App\Livewire\Orders;
use App\Livewire\Products;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立回归验证（不依赖工程师测试文件，独立角度复核 v1.1 关键路径）。
 *
 * 覆盖：认证闭环（含限流 / remember 默认 / 强制改密全链路）、
 * 权限边界（非管理员 403 / 访客 302 / 管理员 200）、
 * 埋点抽样（创建客户 / 删除产品 / 导出订单 / 推进订单）。
 */
class QaIndependentRegressionTest extends TestCase
{
    use RefreshDatabase;

    // ---------- a. 认证闭环 ----------

    public function test_访客访问业务页面全部302到登录页(): void
    {
        Auth::logout();

        foreach (['/documents', '/customers', '/orders', '/ledger', '/files', '/settings', '/users', '/backups'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
    }

    public function test_登录组件remember默认true(): void
    {
        Livewire::test(Login::class)->assertSet('remember', true);
    }

    public function test_错误密码5次后第6次被限流拦截(): void
    {
        User::factory()->create([
            'email' => 'ratelimit@example.com',
            'password' => 'correct-pass-123',
            'is_active' => true,
        ]);
        Auth::logout();

        // 前 5 次全部错误密码
        for ($i = 1; $i <= 5; $i++) {
            Livewire::test(Login::class)
                ->set('email', 'ratelimit@example.com')
                ->set('password', 'wrong-' . $i)
                ->call('submit')
                ->assertHasErrors('email');
        }

        $this->assertTrue(
            RateLimiter::tooManyAttempts('login:127.0.0.1:ratelimit@example.com', 5),
            '5 次失败后应触发限流'
        );

        // 第 6 次即使密码正确也应被限流拦截（尝试次数过多）
        Livewire::test(Login::class)
            ->set('email', 'ratelimit@example.com')
            ->set('password', 'correct-pass-123')
            ->call('submit')
            ->assertHasErrors(['email' => '尝试次数过多，请稍后再试。']);

        $this->assertFalse(Auth::check(), '限流期间不应登录成功');
    }

    public function test_停用用户被拒登(): void
    {
        User::factory()->create([
            'email' => 'disabled2@example.com',
            'password' => 'secret123',
            'is_active' => false,
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'disabled2@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertHasErrors('email');

        $this->assertFalse(Auth::check());
        $this->assertDatabaseMissing('activity_logs', [
            'action' => ActivityLog::ACTION_LOGIN,
            'subject_label' => 'disabled2@example.com',
        ]);
    }

    public function test_强制改密全链路闭环(): void
    {
        // 造一个必须改密的用户
        $user = User::factory()->create([
            'email' => 'forced@example.com',
            'password' => 'password',
            'must_change_password' => true,
        ]);
        Auth::logout();

        // ① 登录成功但被引导到改密页
        Livewire::test(Login::class)
            ->set('email', 'forced@example.com')
            ->set('password', 'password')
            ->call('submit')
            ->assertRedirect(route('password.change'));
        $this->assertTrue(Auth::check());

        // ② 未改密前访问业务页被强制跳改密
        $this->get('/documents')->assertRedirect(route('password.change'));

        // ③ 改密成功：must_change_password 复位、可访问 dashboard 与业务页
        Livewire::test(PasswordChange::class)
            ->set('current_password', 'password')
            ->set('password', 'newpass1234')
            ->set('password_confirmation', 'newpass1234')
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->must_change_password, '改密后 must_change_password 应复位');

        $this->get('/documents')->assertOk();
        $this->get('/')->assertOk();

        // ④ 改密日志存在
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_PASSWORD_CHANGED,
            'user_id' => $user->id,
        ]);
    }

    public function test_登录成功写login日志含user_name快照(): void
    {
        $user = User::factory()->create([
            'email' => 'happy@example.com',
            'password' => 'secret123',
            'name' => '快乐客户王',
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'happy@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_LOGIN,
            'user_id' => $user->id,
            'user_name' => '快乐客户王',
            'subject_type' => 'user',
            'subject_label' => '快乐客户王',
        ]);
    }

    // ---------- b. 权限边界 ----------

    public function test_非管理员访问系统管理页面全部403(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member);

        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('users.create'))->assertForbidden();
        $this->get(route('users.edit', $member->id))->assertForbidden();
        $this->get(route('activity-logs.index'))->assertForbidden();
        $this->get(route('backups.index'))->assertForbidden();
    }

    public function test_访客访问系统管理页面全部302(): void
    {
        Auth::logout();

        $this->get(route('users.index'))->assertRedirect(route('login'));
        $this->get(route('users.create'))->assertRedirect(route('login'));
        $this->get(route('activity-logs.index'))->assertRedirect(route('login'));
        $this->get(route('backups.index'))->assertRedirect(route('login'));
    }

    public function test_管理员访问系统管理页面全部200(): void
    {
        $this->get(route('users.index'))->assertOk();
        $this->get(route('activity-logs.index'))->assertOk();
        $this->get(route('backups.index'))->assertOk();
    }

    // ---------- c. 埋点抽样 ----------

    public function test_创建客户埋点create且user_name快照正确(): void
    {
        $admin = auth()->user();

        Livewire::test(CustomerForm::class)
            ->set('name', 'QA独立客户')
            ->set('contact_name', '陈六')
            ->call('save')
            ->assertRedirect(route('customers.index'));

        $customer = Customer::where('name', 'QA独立客户')->first();
        $this->assertNotNull($customer);

        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_CREATE,
            'subject_type' => 'customer',
            'subject_id' => $customer->id,
            'subject_label' => 'QA独立客户',
            'user_id' => $admin->id,
            'user_name' => $admin->name,
        ]);
    }

    public function test_删除产品埋点delete且name快照先取(): void
    {
        $product = Product::create(['name' => 'QA删除用产品', 'code' => 'QA-DEL-1', 'price' => 9.9, 'cost' => 5.0]);

        Livewire::test(Products::class)->call('delete', $product->id);

        // Product 使用 SoftDeletes：delete() 为软删除，行保留但标记 deleted_at
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_DELETE,
            'subject_type' => 'product',
            'subject_id' => $product->id,
            'subject_label' => 'QA删除用产品',
        ]);
    }

    public function test_导出订单埋点export(): void
    {
        Order::create([
            'order_no' => 'XS-QA-2026-0001',
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_DRAFT,
            'total_amount' => '100.00',
        ]);

        $component = Livewire::test(Orders::class);
        $response = $component->instance()->exportCsv();

        // StreamedResponse 可正常产出，且日志落库
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_EXPORT)
            ->where('subject_type', 'order')
            ->latest('id')
            ->first();
        $this->assertNotNull($log, '导出订单应写入 export 日志');
        $this->assertStringContainsString('导出订单 CSV（1 条）', (string) $log->description);
        $this->assertSame(auth()->user()->name, $log->user_name);
    }

    public function test_推进订单状态埋点update(): void
    {
        $order = Order::create([
            'order_no' => 'XS-QA-2026-0002',
            'type' => Order::TYPE_SALE,
            'status' => Order::STATUS_DRAFT,
            'total_amount' => '200.00',
        ]);

        Livewire::test(Orders::class)->call('advance', $order->id);

        $this->assertSame(Order::STATUS_SHIPPED, $order->fresh()->status, '草稿应推进到已发货');

        $log = ActivityLog::query()
            ->where('action', ActivityLog::ACTION_UPDATE)
            ->where('subject_type', 'order')
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame('XS-QA-2026-0002', $log->subject_label);
        $this->assertStringContainsString('推进到', (string) $log->description);
        $this->assertSame(auth()->user()->name, $log->user_name);
    }
}
