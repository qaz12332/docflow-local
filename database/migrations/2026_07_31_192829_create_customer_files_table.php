<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('file_name')->comment('原始文件名');
            $table->string('file_path')->comment('存储路径（storage/app/public/ 下相对路径）');
            $table->enum('file_type', ['license', 'invoice_info', 'other'])->default('other')
                  ->comment('license=营业执照, invoice_info=开票资料, other=其他');
            $table->unsignedInteger('file_size')->default(0)->comment('文件大小（字节）');
            $table->timestamps();

            $table->index(['customer_id', 'file_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_files');
    }
};
