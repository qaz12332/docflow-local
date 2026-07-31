<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // 原始文档表已含 order_id（无外键），这里仅补外键约束
            if (! Schema::hasColumn('documents', 'order_id')) {
                $table->unsignedBigInteger('order_id')->nullable()->after('customer_id');
            }
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
            if (Schema::hasColumn('documents', 'order_id')) {
                $table->dropColumn('order_id');
            }
        });
    }
};
