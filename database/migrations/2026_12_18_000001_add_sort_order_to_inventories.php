<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v5.3.0：库存手动排序。
 *
 * 手机首页「库存速览」支持拖动调整顺序（与记账页「进出存」同步展示同一顺序）。
 * 仅新增可空排序列：NULL = 未手动排过，仍按既有默认规则（数量升序 / 名称）展示。
 * 不改任何库存数量、进出存口径；可安全回滚（只删排序列）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventories') || Schema::hasColumn('inventories', 'sort_order')) {
            return;
        }

        Schema::table('inventories', function (Blueprint $table) {
            $table->integer('sort_order')->nullable()->after('remark');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('inventories') || ! Schema::hasColumn('inventories', 'sort_order')) {
            return;
        }

        Schema::table('inventories', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
