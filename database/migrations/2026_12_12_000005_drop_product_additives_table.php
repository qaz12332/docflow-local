<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * v2.0.0：删除「添加剂组合成产品」台账整表。
     *
     * 客户现场 v1.7 无此表 → up() 的 hasTable 守卫安全跳过；
     * 本地 5 条台账按拍板直接删除，不迁移保留。
     *
     * down() 重建为 v1.9 终态表（不含 dosage）：连退两步时 dosage 由
     * 000003 down() 加回，避免重复加列（架构设计 §6.2-1）。
     * 历史 000002_create / 000003_drop_dosage 逐字不动，保证迁移链可回放。
     */
    public function up(): void
    {
        if (Schema::hasTable('product_additives')) {
            Schema::drop('product_additives');
        }
    }

    public function down(): void
    {
        // hasTable 守卫：重复回滚不报错。
        if (! Schema::hasTable('product_additives')) {
            Schema::create('product_additives', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products');
                $table->foreignId('additive_product_id')->constrained('products');
                // 不重建 dosage：由 000003 down() 负责加回，避免连退重复加列。
                $table->string('remark')->nullable()->comment('备注·选填');
                $table->timestamps();

                $table->index(['product_id']);
            });
        }
    }
};
