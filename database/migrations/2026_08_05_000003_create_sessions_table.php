<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 补建会话表（修复网页登录 419 / CSRF 会话对不上的问题）。
     *
     * 说明：Laravel 12 的起始迁移 0001_01_01_000000_create_users_table 在同一文件里
     * 也会创建 sessions 表。为兼容两种部署状态，这里用 hasTable 做幂等保护：
     *  - 全新数据库：起始迁移已建好 sessions，此处跳过，避免重复建表导致 migrate 失败；
     *  - 旧镜像已跑过起始迁移（migrations 表已记为完成）但当时未含 sessions 的生产库：
     *    此处补建，确保会话可持久化。
     * 表结构与 Laravel 默认一致，不加外键约束，规避 SQLite 上 FK 约束的坑。
     */
    public function up(): void
    {
        if (!Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
