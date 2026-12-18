<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v5.7.0：邮件正文模板编辑——在 mail_settings 上加 templates JSON 列。
 *
 * 结构：{ "quotation": {"subject": "...", "body": "..."}, ... }，
 * 仅保存用户自定义过的类型；未自定义的走 config/mail_templates.php 的默认模板。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mail_settings')) {
            return;
        }
        if (Schema::hasColumn('mail_settings', 'templates')) {
            return;
        }

        Schema::table('mail_settings', function (Blueprint $table) {
            $table->json('templates')->nullable()->after('from_name')->comment('各单据类型的自定义邮件主题/正文模板');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('mail_settings') && Schema::hasColumn('mail_settings', 'templates')) {
            Schema::table('mail_settings', function (Blueprint $table) {
                $table->dropColumn('templates');
            });
        }
    }
};
