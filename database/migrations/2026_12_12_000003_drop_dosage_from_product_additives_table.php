<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * v1.9.0：添加剂台账删除「用量」列。
     *
     * 用量是生产时可调的参数，不该固定记在产品配方里；添加剂回归纯台账
     * （产品 + 备注），从物理列层面杜绝误导与误用。
     *
     * 保留 000002_create 不动：新鲜库先建含 dosage 的表，再由本 migration 删掉，
     * 终态一致；migrate:rollback 先把列加回、再撤 000002 删表，完整可逆。
     */
    public function up(): void
    {
        Schema::table('product_additives', function (Blueprint $table) {
            $table->dropColumn('dosage');
        });
    }

    public function down(): void
    {
        Schema::table('product_additives', function (Blueprint $table) {
            $table->string('dosage')->nullable()->comment('用量·自由文本·如 0.5 g/L');
        });
    }
};
