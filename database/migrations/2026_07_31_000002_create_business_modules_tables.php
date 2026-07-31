<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 客户
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable()->comment('客户编号');
            $table->string('name')->comment('客户名称');
            $table->string('contact_name')->nullable()->comment('联系人');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('category')->nullable()->comment('分类：电子/汽车/珠宝/连接器…');
            $table->string('level')->nullable()->comment('分级 A/B/C');
            $table->decimal('credit_limit', 12, 2)->nullable()->comment('信用额度');
            $table->text('remark')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('name');
            $table->index('category');
            $table->index('level');
        });

        // 订单
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no')->comment('订单号');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('type')->default('sale')->comment('sale=销售 / purchase=采购');
            $table->string('status')->default('draft')->comment('draft/shipped/reconciled/settled');
            $table->date('order_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->date('reconcile_date')->nullable();
            $table->date('settle_date')->nullable();
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->string('currency')->default('¥');
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->index('type');
            $table->index('status');
            $table->index('customer_id');
        });

        // 订单明细
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('product_name')->comment('产品名称（快照）');
            $table->string('spec')->nullable()->comment('规格');
            $table->decimal('qty', 12, 2)->default(0);
            $table->string('unit')->nullable();
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        // 销售收入记录
        Schema::create('sales_records', function (Blueprint $table) {
            $table->id();
            $table->date('record_date');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('currency')->default('¥');
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->index('record_date');
        });

        // 原料采购记录
        Schema::create('purchase_records', function (Blueprint $table) {
            $table->id();
            $table->date('record_date');
            $table->string('supplier')->nullable()->comment('供应商');
            $table->string('product_name')->nullable()->comment('产品/原料名称');
            $table->decimal('qty', 12, 2)->default(0);
            $table->string('unit')->nullable();
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->index('record_date');
        });

        // 库存（简易）
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->string('product_name')->comment('产品/原料名称');
            $table->decimal('qty', 12, 2)->default(0);
            $table->string('unit')->nullable();
            $table->timestamp('last_updated')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->unique('product_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventories');
        Schema::dropIfExists('purchase_records');
        Schema::dropIfExists('sales_records');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
    }
};
