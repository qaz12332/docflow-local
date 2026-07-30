<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('type');                                   // quotation|delivery|contract|statement|manual|msds|return|purchase
            $table->string('doc_no')->nullable();                     // 文件编号（自动生成）
            $table->unsignedBigInteger('customer_id')->nullable();    // 关联客户（客户模块上线后启用外键）
            $table->unsignedBigInteger('order_id')->nullable();       // 关联订单（订单模块上线后启用外键）
            $table->string('title');                                  // 标题
            $table->date('issued_date')->nullable();                  // 出具日期
            $table->date('valid_until')->nullable();                  // 有效期至
            $table->string('status')->default('draft');               // draft|issued
            $table->json('data')->nullable();                         // 全部填写字段 + 明细（JSON）
            $table->string('pdf_path')->nullable();                   // 生成后 PDF 存储路径
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
