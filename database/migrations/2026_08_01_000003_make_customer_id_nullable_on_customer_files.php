<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * customer_id 改为可空，使「公司级资料」（如本公司收款资料）可不绑客户独立存在。
     * SQLite 不支持 ALTER COLUMN 改可空性，采用重建表方式。
     */
    public function up(): void
    {
        Schema::create('customer_files_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('file_name')->comment('原始文件名');
            $table->string('file_path')->comment('存储路径（storage/app/public/ 下相对路径）');
            $table->enum('file_type', ['license', 'invoice_info', 'other'])->default('other')
                  ->comment('license=营业执照, invoice_info=开票资料, other=其他');
            $table->unsignedInteger('file_size')->default(0)->comment('文件大小（字节）');
            $table->timestamps();

            $table->index(['customer_id', 'file_type']);
        });

        // 复制现有数据（列顺序一致）
        DB::statement(
            'INSERT INTO customer_files_new (id, customer_id, file_name, file_path, file_type, file_size, created_at, updated_at) '.
            'SELECT id, customer_id, file_name, file_path, file_type, file_size, created_at, updated_at FROM customer_files'
        );

        Schema::drop('customer_files');
        Schema::rename('customer_files_new', 'customer_files');

        // 同步自增序列，避免下次插入主键冲突
        DB::statement(
            "INSERT OR REPLACE INTO sqlite_sequence (name, seq) ".
            "VALUES ('customer_files', (SELECT COALESCE(MAX(id), 0) FROM customer_files))"
        );
    }

    public function down(): void
    {
        // SQLite 的索引名是全库唯一的：up() 把 customer_files_new 重命名为 customer_files 后，
        // 索引仍叫 customer_files_new_customer_id_file_type_index（RENAME 不会同步改索引名）。
        // 直接重建同名索引会报 "index ... already exists"，先删残留索引再走重建流程。
        Schema::table('customer_files', function (Blueprint $table) {
            $table->dropIndex('customer_files_new_customer_id_file_type_index');
        });

        // 回滚：恢复为必填 + cascade（仅保留有客户的记录）
        Schema::create('customer_files_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('file_name')->comment('原始文件名');
            $table->string('file_path')->comment('存储路径（storage/app/public/ 下相对路径）');
            $table->enum('file_type', ['license', 'invoice_info', 'other'])->default('other');
            $table->unsignedInteger('file_size')->default(0);
            $table->timestamps();

            $table->index(['customer_id', 'file_type']);
        });

        DB::statement(
            'INSERT INTO customer_files_new (id, customer_id, file_name, file_path, file_type, file_size, created_at, updated_at) '.
            'SELECT id, customer_id, file_name, file_path, file_type, file_size, created_at, updated_at FROM customer_files WHERE customer_id IS NOT NULL'
        );

        Schema::drop('customer_files');
        Schema::rename('customer_files_new', 'customer_files');

        DB::statement(
            "INSERT OR REPLACE INTO sqlite_sequence (name, seq) ".
            "VALUES ('customer_files', (SELECT COALESCE(MAX(id), 0) FROM customer_files))"
        );
    }
};
