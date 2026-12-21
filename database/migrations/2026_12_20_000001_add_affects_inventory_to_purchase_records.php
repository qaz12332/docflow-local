<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v5.8.0：采购/支出记录新增「是否入库」标记，让所有类别的常用项目勾选入库都能真正生效。
 *
 * - 给 purchase_records 加 boolean affects_inventory 列（默认 false）；
 * - 历史原材料（raw_material）记录回填为 true，保证旧的原材料入库口径不变；
 * - v5.12.0 起 affects_inventory 是「是否入库」的唯一依据：scope 与删除回滚只认该标记；
 *   本迁移的回填负责把历史 raw_material 记录统一补成 true。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('purchase_records')) {
            return;
        }

        if (! Schema::hasColumn('purchase_records', 'affects_inventory')) {
            Schema::table('purchase_records', function (Blueprint $table) {
                $table->boolean('affects_inventory')->default(false)->after('category')
                    ->comment('该支出是否联动库存入库（所有类别可勾选生效）');
            });
        }

        // 历史原材料记录回填为入库；幂等（重复执行结果一致）。
        DB::table('purchase_records')
            ->where('category', 'raw_material')
            ->update(['affects_inventory' => true]);
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_records') && Schema::hasColumn('purchase_records', 'affects_inventory')) {
            Schema::table('purchase_records', function (Blueprint $table) {
                $table->dropColumn('affects_inventory');
            });
        }
    }
};
