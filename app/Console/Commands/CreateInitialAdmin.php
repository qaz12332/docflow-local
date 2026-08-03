<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * 幂等创建初始管理员（D-02 / U-02）。
 *
 * 判据：已存在 is_admin=true 的管理员才跳过；
 * 没有任何用户，或只有普通用户时，都会补建初始管理员。
 * 首次登录会被 EnsureAccountUsable 弹到 /password/change 强制改密。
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

        // password 走 User::casts() 的 'password' => 'hashed' 自动加密（S7）
        User::create([
            'name' => env('ADMIN_NAME', '管理员'),
            'email' => $email,
            'password' => $pwd,
            'is_admin' => true,
            'is_active' => true,
            'must_change_password' => true, // ← 强制首登改密
        ]);

        $this->warn('========================================');
        $this->warn(' 初始管理员已创建，请立即登录并修改密码');
        $this->warn("   账号：{$email}");
        $this->warn("   密码：{$pwd}");
        $this->warn('========================================');

        return self::SUCCESS;
    }
}
