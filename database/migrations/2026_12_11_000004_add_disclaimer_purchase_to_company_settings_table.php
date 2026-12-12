<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 采购订单免责条款：真源存 DB，出厂默认在 config/disclaimer.php。
     * 空值（null）= 使用出厂默认模板，历史采购单备注不受影响。
     */
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->text('disclaimer_purchase')->nullable()->comment('采购订单默认免责条款');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('disclaimer_purchase');
        });
    }
};
