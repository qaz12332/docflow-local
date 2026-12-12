<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 产品配方添加剂台账（纯关联，不关联库存 / 记账 / 财务）。
     *
     * product_id           主产品（挂添加剂的那个产品）
     * additive_product_id  被选作添加剂的产品（来自产品库）
     * 两个外键均指向 products.id 且不设级联，与 product_files 一致：
     * 删关联行不触碰 products；products 软删除也不因本表产生额外副作用。
     */
    public function up(): void
    {
        Schema::create('product_additives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('additive_product_id')->constrained('products');
            $table->string('dosage')->nullable()->comment('用量·自由文本·如 0.5 g/L');
            $table->string('remark')->nullable()->comment('备注·选填');
            $table->timestamps();

            $table->index(['product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_additives');
    }
};
