<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 产品附件表：说明书 manual / SDS msds / 其他 other。
     *
     * 产品使用软删除，外键不设级联，物理附件始终保留；
     * 与单据类型解耦——manual/msds 单据入口隐藏不影响这里的历史附件。
     */
    public function up(): void
    {
        Schema::create('product_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->string('file_name')->comment('原始文件名');
            $table->string('file_path')->comment('相对 storage/app/public/ 的路径');
            $table->string('file_type')->comment('manual/msds/other');
            $table->unsignedInteger('file_size')->default(0)->comment('文件大小（字节）');
            $table->timestamps();

            $table->index(['product_id', 'file_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_files');
    }
};
