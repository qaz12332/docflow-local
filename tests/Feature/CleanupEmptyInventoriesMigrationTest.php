<?php

namespace Tests\Feature;

use App\Models\ConsumptionRecord;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * v2.7.0 R3：历史 qty=0 空库存行的一次性迁移。
 *
 * 验证幂等、备份/回滚，以及 v1.7 现场模拟数据下「只删该删的」。
 */
class CleanupEmptyInventoriesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const BACKUP_TABLE = 'cleanup_empty_inventories_backup';

    /** 取出迁移实例（框架已在 RefreshDatabase 阶段跑过一次 up()）。 */
    private function migration(): Migration
    {
        $migration = require database_path('migrations/2026_12_13_000001_cleanup_empty_inventories.php');
        $this->assertInstanceOf(Migration::class, $migration);

        return $migration;
    }

    public function test_幂等清理只删无引用空行并保留有引用与正常库存(): void
    {
        $empty = Inventory::create(['product_name' => '无引用空行', 'qty' => 0, 'unit' => 'kg']);
        $negative = Inventory::create(['product_name' => '负数空行', 'qty' => -2, 'unit' => 'kg']);
        $withPurchase = Inventory::create(['product_name' => '有进货空行', 'qty' => 0, 'unit' => 'kg']);
        $withConsumption = Inventory::create(['product_name' => '有领料空行', 'qty' => 0, 'unit' => 'kg']);
        $normal = Inventory::create(['product_name' => '正常库存', 'qty' => 5, 'unit' => 'kg']);

        PurchaseRecord::create([
            'record_date' => '2026-08-01', 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '有进货空行', 'qty' => 1, 'unit' => 'kg', 'total' => 1,
        ]);
        ConsumptionRecord::create([
            'record_date' => '2026-08-01',
            // 归一后命中「有领料空行」：写法不同也算有引用。
            'product_name' => ' 有领料空行 ',
            'qty' => 1,
            'unit' => 'kg',
        ]);

        $migration = $this->migration();
        $migration->up();

        $this->assertDatabaseMissing('inventories', ['id' => $empty->id]);
        $this->assertDatabaseMissing('inventories', ['id' => $negative->id]);
        $this->assertDatabaseHas('inventories', ['id' => $withPurchase->id, 'qty' => 0]);
        $this->assertDatabaseHas('inventories', ['id' => $withConsumption->id, 'qty' => 0]);
        $this->assertDatabaseHas('inventories', ['id' => $normal->id, 'qty' => 5]);
        $this->assertSame(2, DB::table(self::BACKUP_TABLE)->count());

        // 再跑一次：无新增删除、无重复备份；有引用的行反复检查仍保留。
        $migration->up();
        $this->assertSame(2, DB::table(self::BACKUP_TABLE)->count());
        $this->assertSame(3, Inventory::count());
    }

    public function test_旧现场无备份表时安全建表且可回滚还原(): void
    {
        Schema::dropIfExists(self::BACKUP_TABLE); // 模拟 v1.7 现场首次升级：备份表尚未存在

        $inv = Inventory::create([
            'product_name' => '历史空行', 'qty' => 0, 'unit' => 'kg', 'remark' => '现场遗留',
        ]);
        $originalId = (int) $inv->id;

        $migration = $this->migration();
        $migration->up();

        $this->assertTrue(Schema::hasTable(self::BACKUP_TABLE));
        $this->assertDatabaseMissing('inventories', ['id' => $originalId]);
        $this->assertSame(1, DB::table(self::BACKUP_TABLE)->count());

        $migration->down();

        $this->assertDatabaseHas('inventories', [
            'id' => $originalId, 'product_name' => '历史空行', 'qty' => 0, 'remark' => '现场遗留',
        ]);
        $this->assertFalse(Schema::hasTable(self::BACKUP_TABLE));
    }

    public function test_回滚时同品名已有新库存行不覆盖新数据(): void
    {
        $old = Inventory::create(['product_name' => '同名空行', 'qty' => 0, 'unit' => 'kg']);
        $oldId = (int) $old->id;

        $migration = $this->migration();
        $migration->up();
        $this->assertDatabaseMissing('inventories', ['id' => $oldId]);

        $newRow = Inventory::create(['product_name' => '同名空行', 'qty' => 8, 'unit' => 'kg']);
        $migration->down();

        $this->assertEquals(8, (float) Inventory::findOrFail($newRow->id)->qty);
        $this->assertSame(1, Inventory::count(), '回滚不得用历史空行覆盖现场新建的同名库存');
    }

    public function test_无空行时迁移不产生备份且重复执行安全(): void
    {
        Inventory::create(['product_name' => '正常库存', 'qty' => 2, 'unit' => 'kg']);

        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertSame(1, Inventory::count());
        $this->assertSame(0, DB::table(self::BACKUP_TABLE)->count());
    }

    public function test_引用表缺失时保守跳过清理(): void
    {
        // 防御性场景：无法证明「无引用」时，一行都不能删。
        Schema::dropIfExists('consumption_records');
        Inventory::create(['product_name' => '无法确认引用', 'qty' => 0, 'unit' => 'kg']);

        $this->migration()->up();

        $this->assertSame(1, DB::table('inventories')->count());
        // 恢复表结构，避免影响后续同一事务内的断言。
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
}
