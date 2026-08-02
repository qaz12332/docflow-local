<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 给支出（purchase_records）加「分类」列：
     * raw_material 原材料采购（联动库存）/ rent 房租 / utilities 水电 / supplies 日常用品 / other 其他。
     * 历史数据默认归为 raw_material（旧逻辑只有原材料采购）。
     */
    public function up(): void
    {
        Schema::table('purchase_records', function (Blueprint $table) {
            $table->string('category')->default('raw_material')->after('record_date')->index();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_records', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
