<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\ActivityLog;
use App\Models\ConsumptionRecord;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v2.7.0 R2/R3：删除入库后的空库存行安全清理 + 进出存展示层兜底过滤。
 *
 * 核心红线：只有「qty 归零且无任何进货/领料记录引用」的行可删；
 * 有历史账引用的品名一律保留库存行，但仍须在展示层避免死数据误伤。
 */
class LedgerEmptyInventoryCleanupTest extends TestCase
{
    use RefreshDatabase;

    /** 辅助：建一笔原材料采购（默认今天，落在进出存默认区间内）。 */
    private function rawPurchase(string $name, float $qty, ?string $date = null): PurchaseRecord
    {
        return PurchaseRecord::create([
            'record_date' => $date ?? now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => $name,
            'qty' => $qty,
            'unit' => 'kg',
            'unit_price' => 1,
            'total' => $qty,
            'affects_inventory' => true,
        ]);
    }

    public function test_删除唯一进货后库存归零且无引用时清空库存行并从进出存消失(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $rec = $this->rawPurchase('硫酸', 5);

        $component = Livewire::test(Ledger::class);
        $this->assertNotNull(collect($component->instance()->stockRows())->firstWhere('key', '硫酸'));

        $component->call('deleteExpense', $rec->id);

        $this->assertSame(0, PurchaseRecord::count());
        $this->assertDatabaseMissing('inventories', ['id' => $inv->id]);
        $this->assertNull(collect($component->instance()->stockRows())->firstWhere('key', '硫酸'));
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_DELETE,
            'subject_type' => 'inventory',
            'subject_id' => $inv->id,
            'subject_label' => '硫酸',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_DELETE,
            'subject_type' => 'ledger',
            'subject_id' => $rec->id,
            'subject_label' => '硫酸',
        ]);
    }

    public function test_库存归零但仍有领料记录时保留库存行且进出存仍显示(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        // 归一品名命中（前后空格 + 大小写归一）：即使写法不同也算真实引用，绝不误删。
        ConsumptionRecord::create([
            'record_date' => now()->toDateString(),
            'product_name' => ' 硫酸 ',
            'qty' => 2,
            'unit' => 'kg',
        ]);
        $rec = $this->rawPurchase('硫酸', 5);

        $component = Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertNotNull(Inventory::find($inv->id), '有领料记录引用时库存行必须保留');
        $this->assertEquals(0, (float) Inventory::findOrFail($inv->id)->qty);
        $row = collect($component->instance()->stockRows())->firstWhere('key', '硫酸');
        $this->assertNotNull($row, '有出库历史的产品即使 qty=0 仍须在进出存显示');
        $this->assertEquals(2.0, (float) $row['out_qty']);
        $this->assertEquals(0.0, (float) $row['remaining']);
    }

    public function test_库存归零但仍有其他进货记录时保留库存行(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $this->rawPurchase('硫酸', 2, now()->subMonth()->toDateString()); // 区间外的历史进货同样是引用
        $rec = $this->rawPurchase('硫酸', 10);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertNotNull(Inventory::find($inv->id), '有其他进货记录引用时库存行必须保留');
        $this->assertEquals(0, (float) Inventory::findOrFail($inv->id)->qty);
        $this->assertSame(1, PurchaseRecord::count());
    }

    public function test_回滚后库存仍大于零时不清理库存行(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $rec = $this->rawPurchase('硫酸', 4);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertNotNull(Inventory::find($inv->id));
        $this->assertEquals(6, (float) Inventory::findOrFail($inv->id)->qty);
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('cleanup_empty_inventories_backup')->count());
    }

    public function test_删除非原材料支出不触碰库存行(): void
    {
        $inv = Inventory::create(['product_name' => '房租', 'qty' => 0, 'unit' => '月']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '房租',
            'qty' => 1,
            'unit' => '月',
            'total' => 100,
        ]);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertNotNull(Inventory::find($inv->id));
        $this->assertEquals(0, (float) Inventory::findOrFail($inv->id)->qty);
        $this->assertSame(0, PurchaseRecord::count());
    }

    public function test_进出存明细删除包装同样触发安全清理(): void
    {
        $inv = Inventory::create(['product_name' => '盐酸', 'qty' => 3, 'unit' => 'L']);
        $rec = $this->rawPurchase('盐酸', 3);

        Livewire::test(Ledger::class)->call('deletePurchaseFromStock', $rec->id);

        $this->assertDatabaseMissing('inventories', ['id' => $inv->id]);
    }

    public function test_进出存过滤空行但保留有记录品名和正常库存(): void
    {
        Inventory::create(['product_name' => '空行无记录', 'qty' => 0, 'unit' => 'kg']);
        Inventory::create(['product_name' => '空行有领料', 'qty' => 0, 'unit' => 'kg']);
        Inventory::create(['product_name' => '正常库存', 'qty' => 3, 'unit' => 'kg']);
        ConsumptionRecord::create([
            'record_date' => now()->toDateString(),
            'product_name' => '空行有领料',
            'qty' => 2,
            'unit' => 'kg',
        ]);

        $rows = Livewire::test(Ledger::class)
            ->assertDontSee('空行无记录')
            ->assertSee('空行有领料')
            ->instance()->stockRows();
        $keys = array_column($rows, 'key');

        $this->assertNotContains('空行无记录', $keys, 'qty=0 且无记录的品名不得出现在进出存');
        $this->assertContains('空行有领料', $keys, '有领料历史的品名即使 qty=0 也必须出现');
        $this->assertContains('正常库存', $keys);

        $row = collect($rows)->firstWhere('key', '空行有领料');
        $this->assertEquals(2.0, (float) $row['out_qty']);
        $this->assertEquals(0.0, (float) $row['remaining']);
    }
}
