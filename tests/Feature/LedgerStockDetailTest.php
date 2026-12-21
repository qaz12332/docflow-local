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
 * v1.7.0 T02（R1/R2）：进/出/存品名明细展开、单条删除与重复入口移除守卫。
 *
 * 核心红线：两个删除包装层只委托原 deleteExpense()/deleteConsumption()，
 * 库存回滚、超库存校验与 ActivityLogger::deleted() 埋点全部沿用核心方法体。
 */
class LedgerStockDetailTest extends TestCase
{
    use RefreshDatabase;

    /** 默认空展开态返回两个空数组；key 经 normName 归一；同 key 收起、异 key 切换。 */
    public function test_展开互斥含归一化key与同key收起(): void
    {
        $component = Livewire::test(Ledger::class);
        $this->assertSame(['purchase' => [], 'consumption' => []], $component->instance()->stockDetailRows());

        $component->call('toggleStockDetail', '  硫酸  ')
            ->assertSet('expandedName', '硫酸')
            ->call('toggleStockDetail', '硫酸')
            ->assertSet('expandedName', null)
            ->call('toggleStockDetail', '硫酸')
            ->assertSet('expandedName', '硫酸')
            ->call('toggleStockDetail', '盐酸')
            ->assertSet('expandedName', '盐酸');

        $this->assertSame(['purchase' => [], 'consumption' => []], $component->instance()->stockDetailRows());
    }

    /** 明细与 stockRows() 同源：同一 normName、同一区间、进货侧同样 rawMaterial()。 */
    public function test_明细口径与汇总同源且区间与类别过滤一致(): void
    {
        $today = now()->toDateString();
        $outside = now()->subMonth()->startOfMonth()->toDateString();

        Inventory::create(['product_name' => '硫酸', 'qty' => 8, 'unit' => 'kg']);
        PurchaseRecord::create([
            'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => ' 硫酸 ', 'qty' => 10, 'unit' => 'kg', 'unit_price' => 1, 'total' => 10, 'affects_inventory' => true,
        ]);
        PurchaseRecord::create([
            'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg', 'unit_price' => 1, 'total' => 5, 'affects_inventory' => true,
        ]);
        PurchaseRecord::create([
            'record_date' => $outside, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸', 'qty' => 100, 'unit' => 'kg', 'unit_price' => 1, 'total' => 100, 'affects_inventory' => true,
        ]);
        PurchaseRecord::create([
            'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '硫酸', 'qty' => 99, 'unit' => 'kg', 'unit_price' => 1, 'total' => 99,
        ]);
        ConsumptionRecord::create([
            'record_date' => $today, 'product_name' => '硫酸 ', 'qty' => 3, 'unit' => 'kg', 'remark' => '车间领用',
        ]);
        ConsumptionRecord::create([
            'record_date' => $outside, 'product_name' => '硫酸', 'qty' => 50, 'unit' => 'kg', 'remark' => '区间外',
        ]);

        $component = Livewire::test(Ledger::class);
        $summary = collect($component->instance()->stockRows())->firstWhere('key', '硫酸');
        $this->assertEquals(15, (float) $summary['in_qty']);
        $this->assertEquals(3, (float) $summary['out_qty']);

        $component->call('toggleStockDetail', '硫酸');
        $detail = $component->instance()->stockDetailRows();

        $this->assertCount(2, $detail['purchase']);
        $this->assertCount(1, $detail['consumption']);
        $this->assertEquals(15, (float) collect($detail['purchase'])->sum('qty'));
        $this->assertEquals(3, (float) collect($detail['consumption'])->sum('qty'));
        $this->assertSame('进货', $detail['purchase'][0]['source']);
        $this->assertSame('领料', $detail['consumption'][0]['source']);
        $this->assertSame('车间领用', $detail['consumption'][0]['remark']);
        $this->assertStringContainsString($today, $detail['consumption'][0]['date']);
    }

    /** 删进货走原 deleteExpense()：库存减回、明细刷新、展开项保持、埋点不丢。 */
    public function test_删进货明细回滚库存且保持展开(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10, 'affects_inventory' => true,
        ]);

        $component = Livewire::test(Ledger::class)
            ->call('toggleStockDetail', '硫酸')
            ->assertSet('expandedName', '硫酸');
        $this->assertCount(1, $component->instance()->stockDetailRows()['purchase']);

        $component->call('deletePurchaseFromStock', $rec->id)
            ->assertSet('expandedName', '硫酸');

        $this->assertSame(0, PurchaseRecord::count());
        $this->assertEquals(5, (float) Inventory::findOrFail($inv->id)->qty);
        $this->assertSame([], $component->instance()->stockDetailRows()['purchase']);
        $summary = collect($component->instance()->stockRows())->firstWhere('key', '硫酸');
        $this->assertEquals(0, (float) $summary['in_qty']);
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_DELETE,
            'subject_type' => 'ledger',
            'subject_id' => $rec->id,
            'subject_label' => '硫酸',
        ]);
    }

    /** 删领料走原 deleteConsumption()：库存加回、明细刷新、展开项保持、埋点不丢。 */
    public function test_删领料明细加回库存且保持展开(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $rec = ConsumptionRecord::create([
            'record_date' => now()->toDateString(),
            'product_name' => '硫酸',
            'qty' => 3,
            'unit' => 'kg',
            'remark' => '车间领用',
        ]);

        $component = Livewire::test(Ledger::class)->call('toggleStockDetail', '硫酸');
        $this->assertCount(1, $component->instance()->stockDetailRows()['consumption']);

        $component->call('deleteConsumptionFromStock', $rec->id)
            ->assertSet('expandedName', '硫酸');

        $this->assertSame(0, ConsumptionRecord::count());
        $this->assertEquals(8, (float) Inventory::findOrFail($inv->id)->qty);
        $this->assertSame([], $component->instance()->stockDetailRows()['consumption']);
        $summary = collect($component->instance()->stockRows())->firstWhere('key', '硫酸');
        $this->assertEquals(0, (float) $summary['out_qty']);
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_DELETE,
            'subject_type' => 'ledger',
            'subject_id' => $rec->id,
            'subject_label' => '硫酸',
        ]);
    }

    /** 展开区块渲染两小表、每条带 wire:confirm 明确删哪笔；改日期区间后展开项保持。 */
    public function test_展开区块渲染删除确认文案且改区间保持展开(): void
    {
        $purchase = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg', 'unit_price' => 1, 'total' => 5, 'affects_inventory' => true,
        ]);
        $consumption = ConsumptionRecord::create([
            'record_date' => now()->toDateString(),
            'product_name' => '硫酸',
            'qty' => 2,
            'unit' => 'kg',
            'remark' => '领料备注',
        ]);

        Livewire::test(Ledger::class)
            ->call('toggleStockDetail', '硫酸')
            ->assertSet('expandedName', '硫酸')
            ->assertSeeHtml('wire:click="toggleStockDetail(\'硫酸\')"')
            ->assertSeeHtml('进货明细')
            ->assertSeeHtml('领料明细')
            ->assertSeeHtml('wire:click="deletePurchaseFromStock(' . $purchase->id . ')"')
            ->assertSeeHtml('确定删除这笔进货：')
            ->assertSeeHtml('删除后库存会自动减回。')
            ->assertSeeHtml('wire:click="deleteConsumptionFromStock(' . $consumption->id . ')"')
            ->assertSeeHtml('确定删除这笔领料：')
            ->assertSeeHtml('删除后库存会自动加回。')
            ->set('stockFrom', now()->subDays(3)->toDateString())
            ->assertSet('expandedName', '硫酸');
    }

    /** R2：DOM 无 openQuickItemManager 入口；＋新建常用项目仍打开含清单/编辑/删除的抽屉。 */
    public function test_删重复入口后新建入口仍保留抽屉清单编辑删除(): void
    {
        Livewire::test(Ledger::class)
            ->assertDontSeeHtml('wire:click="openQuickItemManager"')
            ->assertSeeHtml('wire:click="openNewQuickItem"')
            ->call('openNewQuickItem')
            ->assertSet('showQuickItemManager', true)
            ->assertSee('管理常用项目')
            ->assertSeeHtml('wire:submit.prevent="saveQuickItem"')
            ->assertSeeHtml('wire:click="editQuickItem(')
            ->assertSeeHtml('wire:click="deleteQuickItem(');
    }
}
