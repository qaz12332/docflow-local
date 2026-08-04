<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/**
 * 幂等创建初始管理员（D-02 / U-02）。
 *
 * 判据：已存在 is_admin=true 的管理员才跳过；
 * 没有任何用户，或只有普通用户时，都会补建初始管理员。
 * 首次登录会被 EnsureAccountUsable 弹到 /password/change 强制改密。
 *
 * 并发安全：app 与 scheduler 双容器会同时执行本命令，"先查后插"不是原子操作，
 * 两个进程可能同时通过 exists() 检查并各自 insert，后到者会撞 users.email
 * 唯一约束。这里捕获该唯一约束异常并按"另一容器已率先创建"处理，避免抛栈
 * 中断 entrypoint（set -e）。
 */
class CreateInitialAdmin extends Command
{
    protected $signature = 'app:create-initial-admin';

    protected $description = '幂等创建初始管理员（已存在管理员才跳过）';

    public function handle(): int
    {
        if (User::query()->where('is_admin', true)->exists()) {
            $this->info('已存在管理员，跳过初始管理员创建。');

            return self::SUCCESS;
        }

        $email = env('ADMIN_EMAIL', 'admin@u-plating.local');
        $pwd = env('ADMIN_PASSWORD', 'UPlating@2026');

        try {
            // password 走 User::casts() 的 'password' => 'hashed' 自动加密（S7）
            User::create([
                'name' => env('ADMIN_NAME', '管理员'),
                'email' => $email,
                'password' => $pwd,
                'is_admin' => true,
                'is_active' => true,
                'must_change_password' => true, // ← 强制首登改密
            ]);
        } catch (QueryException $e) {
            // 双容器竞态：另一进程已抢先插入同一 email，唯一约束冲突视为"已创建"。
            if (! $this->isUniqueConstraintViolation($e)) {
                throw $e;
            }

            $this->info('已存在管理员，跳过初始管理员创建。');

            return self::SUCCESS;
        }

        $this->warn('========================================');
        $this->warn(' 初始管理员已创建，请立即登录并修改密码');
        $this->warn("   账号：{$email}");
        $this->warn("   密码：{$pwd}");
        $this->warn('========================================');

        return self::SUCCESS;
    }

    /**
     * 判断数据库异常是否为唯一约束冲突。
     *
     * SQLite 抛 SQLSTATE[23000] + "UNIQUE constraint failed"；
     * 同时兼容 MySQL(1062) / PostgreSQL(23505) 的整数 errorInfo 码。
     */
    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        if (str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            return true;
        }

        return in_array((string) $e->getCode(), ['23000', '23505'], true);
    }
}
