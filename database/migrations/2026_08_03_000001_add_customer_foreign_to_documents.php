<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 中-1 修复：给 documents.customer_id 补外键约束。
     * 此前该列仅是无约束的 unsignedBigInteger，可写入不存在的客户 id，
     * 导致导出/渲染时 $doc->customer->name 静默为 null 甚至 500。
     * 先清理孤儿引用（置空），再加外键（客户删除时置空，不级联删文档）。
     */
    public function up(): void
    {
        // 清理孤儿引用：指向不存在客户的文档 customer_id 置空
        DB::statement(
            'UPDATE documents SET customer_id = NULL '
            . 'WHERE customer_id IS NOT NULL AND customer_id NOT IN (SELECT id FROM customers)'
        );

        Schema::table('documents', function ($table) {
            $table->foreign('customer_id')
                  ->references('id')
                  ->on('customers')
                  ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function ($table) {
            $table->dropForeign(['customer_id']);
        });
    }
};
