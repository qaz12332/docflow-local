<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * v1.1.0 多用户化：users 表新增认证 / 账号管理字段。
     *
     * ⚠️ 硬约束：must_change_password 默认必须是 false。
     * 若默认 true，UserFactory 造出的测试用户会被 EnsureAccountUsable 全部弹到改密页，
     * 103 个存量测试当场全红。只有 CreateInitialAdmin 建的首个管理员显式置 true。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
            $table->boolean('is_active')->default(true)->after('is_admin');
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
        });

        Schema::table('users', fn (Blueprint $t) => $t->index(['is_active'], 'users_is_active_index'));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_is_active_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'is_active', 'must_change_password', 'last_login_at']);
        });
    }
};
