<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v1.5.0 R1 底座：快捷支出项目由 config 常量升级为共享 DB 清单。
 *
 * 本轮唯一新增表；不新增 user_id（所有账号共用），不存 product/category_label
 * （由 Ledger 现算派生），不动任何现有表结构与历史数据。
 */
return new class extends Migration
{
    /**
     * 建表 + 表空时灌入与 config/ledger_quick_items.php 对齐的 7 项种子。
     */
    public function up(): void
    {
        Schema::create('quick_expense_items', function (Blueprint $table) {
            $table->id();
            // 稳定业务键：兼容存量 selectQuickItem('rent'/'bucket'/...) 固定字符串键；
            // 新增项保存后回填 'item_<id>'；nullable 以便新增时先插后回填，unique 保证稳定。
            $table->string('item_key', 60)->nullable()->unique();
            $table->string('name', 60);                         // 按钮显示名 / 普通项带出项目名
            $table->string('category', 20)->default('other');   // rent/utilities/supplies/raw_material/other
            $table->boolean('inventory')->default(false);       // 是否触发入库
            $table->boolean('is_active')->default(true);        // 停用不显示，历史不受影响
            $table->unsignedInteger('sort_order')->default(0);  // 升序即按钮顺序
            $table->timestamps();
        });

        // 种子只灌一次：表空才灌入，与 config/ledger_quick_items.php 7 项一致；
        // 用户改名/新增/删除后重跑迁移不会覆盖或产生重复种子。
        if (DB::table('quick_expense_items')->count() === 0) {
            $now = now()->format('Y-m-d H:i:s');
            DB::table('quick_expense_items')->insert([
                ['item_key' => 'rent', 'name' => '房租', 'category' => 'rent', 'inventory' => false, 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['item_key' => 'utilities', 'name' => '水电', 'category' => 'utilities', 'inventory' => false, 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['item_key' => 'bucket', 'name' => '桶', 'category' => 'supplies', 'inventory' => false, 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
                ['item_key' => 'printer', 'name' => '打印机', 'category' => 'supplies', 'inventory' => false, 'is_active' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
                ['item_key' => 'supplies', 'name' => '日常耗材', 'category' => 'supplies', 'inventory' => false, 'is_active' => true, 'sort_order' => 5, 'created_at' => $now, 'updated_at' => $now],
                ['item_key' => 'chemical', 'name' => '化学品采购', 'category' => 'raw_material', 'inventory' => true, 'is_active' => true, 'sort_order' => 6, 'created_at' => $now, 'updated_at' => $now],
                ['item_key' => 'other', 'name' => '其他', 'category' => 'other', 'inventory' => false, 'is_active' => true, 'sort_order' => 7, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    /**
     * 完整回滚：仅 drop 新表，不触碰任何历史表与历史数据。
     */
    public function down(): void
    {
        Schema::dropIfExists('quick_expense_items');
    }
};
