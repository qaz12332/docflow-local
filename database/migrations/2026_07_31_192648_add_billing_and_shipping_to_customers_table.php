<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // 开票资料（从营业执照 / 开票收款资料提取）
            $table->string('tax_number')->nullable()->after('address')->comment('统一社会信用代码 / 税号');
            $table->string('bank_name')->nullable()->after('tax_number')->comment('开户行');
            $table->string('bank_account')->nullable()->after('bank_name')->comment('银行账号');

            // 收货地址（与营业执照地址区分，实际送货用）
            $table->text('shipping_address')->nullable()->after('bank_account')->comment('收货地址（可能与营业执照地址不同）');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['tax_number', 'bank_name', 'bank_account', 'shipping_address']);
        });
    }
};
