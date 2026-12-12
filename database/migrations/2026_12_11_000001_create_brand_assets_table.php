<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 品牌资产表：Logo / 证照 / 多版本印章的唯一真源。
     *
     * 设计红线：只加新表，不动 company_settings.seals 等任何现有列；
     * 软删除保留物理文件，历史单据的印章快照始终可用。
     */
    public function up(): void
    {
        Schema::create('brand_assets', function (Blueprint $table) {
            $table->id();
            $table->string('kind')->comment('logo/license_business/license_invoice/seal_business/seal_finance/seal_warehouse');
            $table->string('label')->nullable()->comment('展示名/备注，如「业务章-带编号版」');
            $table->string('file_name')->comment('原始文件名');
            $table->string('file_path')->comment('相对 storage/app/public/ 的路径');
            $table->unsignedInteger('file_size')->default(0)->comment('文件大小（字节）');
            $table->boolean('is_default')->default(false)->comment('同类仅一条 true；Logo 用默认项标识当前版本');
            $table->unsignedInteger('sort_order')->default(0)->comment('列表排序');
            $table->softDeletes();
            $table->timestamps();

            // 不加唯一约束：同一 kind 下允许多条 is_default=false
            $table->index(['kind', 'is_default']);
            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_assets');
    }
};
