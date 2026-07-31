<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable()->comment('产品编号');
            $table->string('name')->comment('产品名称');
            $table->string('category')->nullable()->comment('分类：镀液/添加剂/预处理/后处理/设备耗材');
            $table->string('spec')->nullable()->comment('规格');
            $table->string('unit')->nullable()->comment('单位：桶/瓶/L/kg/件');
            $table->decimal('price', 14, 2)->default(0)->comment('标准售价');
            $table->decimal('cost', 14, 2)->nullable()->comment('成本价（用于毛利分析）');
            $table->string('supplier')->nullable()->comment('默认供应商');
            $table->text('remark')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('name');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
