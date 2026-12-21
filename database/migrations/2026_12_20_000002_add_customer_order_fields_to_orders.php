<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v5.9.0：订单新增选填「客户单号」「客户订单日期」——客户自己的订单号 / 客户发单日，
 * 便于按客户原单号检索与对账。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        $hasNo = Schema::hasColumn('orders', 'customer_order_no');
        $hasDate = Schema::hasColumn('orders', 'customer_order_date');
        if ($hasNo && $hasDate) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) use ($hasNo, $hasDate) {
            if (! $hasNo) {
                $table->string('customer_order_no', 60)->nullable()->after('order_no')->comment('客户单号 / 客户 PO 号');
            }
            if (! $hasDate) {
                $table->date('customer_order_date')->nullable()->after('order_date')->comment('客户订单日期');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        $hasNo = Schema::hasColumn('orders', 'customer_order_no');
        $hasDate = Schema::hasColumn('orders', 'customer_order_date');
        if (! $hasNo && ! $hasDate) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) use ($hasNo, $hasDate) {
            if ($hasNo) {
                $table->dropColumn('customer_order_no');
            }
            if ($hasDate) {
                $table->dropColumn('customer_order_date');
            }
        });
    }
};
