<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * v1.1.0 操作日志表（U-04 / U-05）。
     *
     * 设计要点：
     * - user_id 外键 nullOnDelete：用户被删除后日志永久保留；
     * - user_name / subject_label 双快照：用户改名 / 对象删除后日志依然可读；
     * - subject_type 存业务短名（document/customer/order/...），不存 FQCN；
     * - subject_id 不加外键：对象删除后日志保留 id 痕迹；
     * - 只有 created_at，没有 updated_at：日志不可变。
     */
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 120)->nullable();      // 快照
            $table->string('action', 40);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 191)->nullable();  // 快照
            $table->string('description', 255)->nullable();
            $table->string('ip_address', 45)->nullable();      // 兼容 IPv6
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['user_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
