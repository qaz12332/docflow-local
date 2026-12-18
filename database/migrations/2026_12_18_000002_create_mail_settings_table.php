<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v5.6.0：发件邮箱（SMTP）设置表——系统设置页可随时替换发件邮箱 / 授权码 / 服务器。
 *
 * 单行（id=1）保存；password 列由模型 encrypted cast 加密存储（依赖 APP_KEY）。
 * 不影响现有 .env 的 MAIL_* 配置（未填写时沿用 .env）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mail_settings')) {
            return;
        }

        Schema::create('mail_settings', function (Blueprint $table) {
            $table->id();
            $table->string('host')->nullable()->comment('SMTP 服务器，如 smtp.qq.com');
            $table->unsignedInteger('port')->nullable()->comment('端口，如 465 / 587');
            $table->string('encryption', 10)->default('ssl')->comment('ssl | tls | none');
            $table->string('username')->nullable()->comment('SMTP 登录账号（通常为完整邮箱地址）');
            $table->text('password')->nullable()->comment('密码 / 授权码（加密存储）');
            $table->string('from_address')->nullable()->comment('发件人邮箱');
            $table->string('from_name')->nullable()->comment('发件人显示名称');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_settings');
    }
};
