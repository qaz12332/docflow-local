<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 合同（contract）的「关联报价单」原本借用了 order_id 列，
     * 但 order_id 有外键约束指向 orders.id，导致保存关联了报价单的合同直接报外键错误。
     * 这里新增独立的 quotation_id（外键指向 documents.id），与 order_id 彻底分开。
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('quotation_id')->nullable()->after('order_id');
            $table->foreign('quotation_id')->references('id')->on('documents')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['quotation_id']);
            $table->dropColumn('quotation_id');
        });
    }
};
