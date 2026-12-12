<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 给产品加「药水系列」列：与 category 完全独立，二者可叠加筛选。
     * 历史行保持 null，不改变任何现有列语义。
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('series')->nullable()->after('category')->comment('药水系列');
            $table->index('series');
        });
    }

    public function down(): void
    {
        // SQLite 不允许直接 drop 带索引的列：先删索引，再删列。
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['series']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('series');
        });
    }
};
