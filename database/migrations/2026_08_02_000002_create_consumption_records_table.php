<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 生产消耗（领料）台账：从库存中扣减原料，仅做库存出入，不重复计入利润。
     */
    public function up(): void
    {
        Schema::create('consumption_records', function (Blueprint $table) {
            $table->id();
            $table->date('record_date');
            $table->string('product_name');
            $table->decimal('qty', 12, 2)->default(0);
            $table->string('unit')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumption_records');
    }
};
