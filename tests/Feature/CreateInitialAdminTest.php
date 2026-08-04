<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 回归：app:create-initial-admin 的幂等性与双容器并发安全。
 *
 * 背景：NAS 上 app 与 scheduler 两个容器共享同一份 SQLite，entrypoint 会各自执行本命令。
 * 「先 exists() 查、再 create() 插」不是原子操作，两个进程可能同时通过检查并各自 insert，
 * 后到者撞 users.email 唯一约束抛 QueryException —— 在 set -e 的 entrypoint 里等于容器启动失败。
 * 修复后该唯一约束冲突被捕获并按「另一容器已抢先创建」处理，命令以 SUCCESS 退出。
 *
 * 注意：Tests\TestCase::setUp() 会为所有用 RefreshDatabase 的测试预置一个管理员并 actingAs，
 * 因此每个用例都必须先 User::query()->delete() 还原「空库首启」语义。
 */
class CreateInitialAdminTest extends TestCase
{
    use RefreshDatabase;

    /** 命令内部解析初始管理员邮箱的方式，测试保持一致以免默认值漂移导致误判。 */
    private function adminEmail(): string
    {
        return env('ADMIN_EMAIL', 'admin@u-plating.local');
    }

    /**
     * A1 空库首启：没有任何用户时应创建唯一一个管理员，并提示立即改密。
     */
    public function test_空库首启会创建初始管理员(): void
    {
        User::query()->delete();

        $exitCode = Artisan::call('app:create-initial-admin');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, '空库首启必须以 SUCCESS(0) 退出，否则 entrypoint set -e 会中断容器启动');
        $this->assertSame(1, User::query()->where('is_admin', true)->count(), '空库首启应恰好创建 1 个管理员');
        $this->assertStringContainsString('初始管理员已创建', $output, '应输出初始管理员已创建的提示');

        $admin = User::query()->where('is_admin', true)->sole();
        $this->assertSame($this->adminEmail(), $admin->email, '初始管理员邮箱应取自 ADMIN_EMAIL（默认 admin@u-plating.local）');
        $this->assertTrue((bool) $admin->must_change_password, '初始管理员必须被强制首登改密');
        $this->assertTrue((bool) $admin->is_active, '初始管理员应为启用状态，否则无法登录');
    }

    /**
     * A2 已有管理员：命令幂等，不重复创建、不报错。
     */
    public function test_已存在管理员时跳过且不重复创建(): void
    {
        User::query()->delete();
        User::factory()->create(['is_admin' => true]);

        $exitCode = Artisan::call('app:create-initial-admin');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, '已存在管理员时应以 SUCCESS(0) 退出');
        $this->assertSame(1, User::query()->where('is_admin', true)->count(), '已存在管理员时不应新增管理员');
        $this->assertStringContainsString('已存在管理员，跳过', $output, '应输出跳过创建的提示');
    }

    /**
     * A3 双容器竞态：另一容器已抢先插入同邮箱账号。
     *
     * 构造方式：预置一个 is_admin=false 但 email 与初始管理员相同的用户 ——
     * 这样 where('is_admin', true)->exists() 为 false，命令会继续走到 create()
     * 并撞上 users.email 唯一约束，正好覆盖 catch(QueryException) 分支。
     * 断言命令不抛栈、不以非 0 退出，即证明并发下 entrypoint 不再被中断。
     */
    public function test_唯一约束冲突时按已创建处理而不抛异常(): void
    {
        User::query()->delete();
        User::factory()->create([
            'is_admin' => false,
            'email' => $this->adminEmail(),
        ]);

        $exitCode = Artisan::call('app:create-initial-admin');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, '唯一约束冲突应被视为「另一容器已创建」并 SUCCESS 退出，不能非 0 中断 entrypoint');
        $this->assertSame(1, User::query()->count(), '冲突分支不应产生重复用户');
        $this->assertStringContainsString('已存在管理员，跳过', $output, '冲突分支应复用「已存在管理员，跳过」提示');
    }
}
