<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->comment('公司全称');
            $table->string('brand_name')->nullable()->comment('品牌名，如 U-Plating');
            $table->string('tax_number')->nullable()->comment('税号');
            $table->string('address')->nullable()->comment('注册/经营地址');
            $table->string('phone')->nullable()->comment('联系电话');
            $table->string('fax')->nullable()->comment('传真');
            $table->string('email')->nullable()->comment('公司邮箱');
            $table->string('bank_name')->nullable()->comment('开户银行');
            $table->string('bank_account')->nullable()->comment('银行账号');
            $table->string('logo_path')->nullable()->comment('LOGO 路径');
            $table->json('seals')->nullable()->comment('印章路径集合 finance/warehouse/business');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
