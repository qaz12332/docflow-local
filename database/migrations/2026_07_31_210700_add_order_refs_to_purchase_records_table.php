<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 采购订单「已结款」时按明细行自动生成采购记录，需关联回订单/订单明细以便去重与反查。
     */
    public function up(): void
    {
        Schema::table('purchase_records', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('id')->constrained('orders')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->after('order_id')->constrained('order_items')->nullOnDelete();
            $table->index('order_id');
            $table->index('order_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_records', function (Blueprint $table) {
            $table->dropIndex(['order_item_id']);
            $table->dropIndex(['order_id']);
            $table->dropConstrainedForeignId('order_item_id');
            $table->dropConstrainedForeignId('order_id');
        });
    }
};
