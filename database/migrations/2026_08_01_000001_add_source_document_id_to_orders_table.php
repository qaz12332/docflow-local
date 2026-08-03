<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 订单 ← 文档 关联：记录该销售/采购订单是由哪张报价单/送货单生成的。
     * 解决「先有报价单才有订单」的业务逻辑（订单关联报价单，而非报价单关联订单）。
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('source_document_id')
                ->nullable()
                ->after('customer_id')
                ->constrained('documents')
                ->nullOnDelete();
            $table->index('source_document_id');
        });
    }

    public function down(): void
    {
        // SQLite 不允许直接 drop 带索引的列：up() 里显式建了 source_document_id 索引，
        // 必须先删索引再删列，否则 migrate:rollback 会报
        // "error in index orders_source_document_id_index after drop column"。
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['source_document_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_document_id');
        });
    }
};
