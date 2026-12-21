<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\ConsumptionRecord;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use App\Models\QuickExpenseItem;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_支出_原材料采购_进库存且分类正确(): void
    {
        Livewire::test(Ledger::class)
            ->set('exp_date', '2026-08-02')
            ->set('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '5')
            ->call('addExpense');

        $this->assertDatabaseHas('purchase_records', [
            'category' => 'raw_material',
            'product_name' => '硫酸',
            'qty' => '10.00',
            'total' => '50.00',
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_name' => '硫酸',
            'qty' => '10.00',
            'unit' => 'kg',
        ]);
    }

    public function test_支出_房租_只记花费不动库存(): void
    {
        // 先放一点库存，验证房租不会改它
        Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->set('exp_date', '2026-08-02')
            ->set('exp_category', PurchaseRecord::CATEGORY_RENT)
            ->set('exp_product', '8月房租')
            ->set('exp_amount', '3000')
            ->call('addExpense');

        $this->assertDatabaseHas('purchase_records', [
            'category' => 'rent',
            'product_name' => '8月房租',
            'total' => '3000.00',
            'qty' => '1.00', // v5.1.0 R1：数量留空默认 1，金额仍为 3000
        ]);
        // 库存未被房租影响
        $this->assertEquals('10.00', Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_生产消耗_扣减库存(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->set('con_date', '2026-08-02')
            ->set('con_inventory_id', $inv->id)
            ->set('con_qty', '4')
            ->call('addConsumption');

        $this->assertDatabaseHas('consumption_records', [
            'product_name' => '硫酸',
            'qty' => '4.00',
            'unit' => 'kg',
        ]);
        $this->assertEquals('6.00', Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_生产消耗_超库存报错且不扣减(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->set('con_date', '2026-08-02')
            ->set('con_inventory_id', $inv->id)
            ->set('con_qty', '999')
            ->call('addConsumption')
            ->assertHasErrors('con_qty');

        $this->assertEquals('10.00', Inventory::where('product_name', '硫酸')->first()->qty);
        $this->assertEquals(0, ConsumptionRecord::count());
    }

    public function test_删除原材料采购_回滚库存至零且清理无引用空库存行(): void
    {
        Livewire::test(Ledger::class)
            ->set('exp_date', '2026-08-02')
            ->set('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '5')
            ->call('addExpense');

        $rec = PurchaseRecord::where('product_name', '硫酸')->first();
        $this->assertEquals('10.00', Inventory::where('product_name', '硫酸')->first()->qty);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertEquals(0, PurchaseRecord::count());
        // v2.7.0：qty 归零且无其他记录引用 → 空库存行被清理，进出存不再显示该品名。
        $this->assertSame(0, Inventory::where('product_name', '硫酸')->count());
    }

    public function test_删除消耗_回滚库存(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        Livewire::test(Ledger::class)
            ->set('con_date', '2026-08-02')
            ->set('con_inventory_id', $inv->id)
            ->set('con_qty', '4')
            ->call('addConsumption');

        $rec = ConsumptionRecord::first();
        Livewire::test(Ledger::class)->call('deleteConsumption', $rec->id);

        $this->assertEquals(0, ConsumptionRecord::count());
        $this->assertEquals('10.00', Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_收入只读_不提供手动登记入口(): void
    {
        // 仅验证 SalesRecord 表可写（历史手动数据存在时还能显示），且组件无 addSale 方法
        $this->assertFalse(method_exists(Ledger::class, 'addSale'));
        $this->assertFalse(method_exists(Ledger::class, 'deleteSale'));
        SalesRecord::create(['record_date' => '2026-08-02', 'amount' => 100]);
        $this->assertEquals(1, SalesRecord::count());
    }

    // ===== 以下为 v1.4.0 R1 追加用例；上方 7 条原有断言一字未改 =====

    public function test_快捷按钮_桶带出项目名与类别且普通支出不动库存(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'bucket')
            ->assertSet('exp_product', '桶')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_SUPPLIES)
            ->set('exp_amount', '88')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'category' => 'supplies',
            'product_name' => '桶',
            'total' => '88.00',
        ]);
        // 桶属于日常用品，不进库存
        $this->assertEquals(0, (int) Inventory::where('product_name', '桶')->count());
        $this->assertEquals('10.00', Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_快捷按钮_其他项目名为空需手动填写(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'other')
            ->assertSet('exp_product', '')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_OTHER)
            ->set('exp_product', '团建')
            ->set('exp_amount', '200')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'category' => 'other',
            'product_name' => '团建',
            'total' => '200.00',
        ]);
    }

    public function test_化学品采购_数量乘单价自动回填金额(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_price', '5')
            ->assertSet('exp_amount', '50.00')
            ->assertSet('expAmountOverridden', false);
    }

    public function test_化学品采购_改金额反算单价后total与所见一致且入库(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '5')
            ->assertSet('exp_amount', '50.00')
            ->set('exp_amount', '60')
            ->assertSet('expAmountOverridden', true)
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'category' => 'raw_material',
            'product_name' => '硫酸',
            'qty' => '10.00',
            'total' => '60.00',
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_name' => '硫酸',
            'qty' => '10.00',
            'unit' => 'kg',
        ]);
    }

    public function test_金额被改后重填数量_金额重新回填且清除改过标记(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_qty', '10')
            ->set('exp_price', '5')
            ->assertSet('exp_amount', '50.00')
            ->set('exp_amount', '60')
            ->assertSet('expAmountOverridden', true)
            ->set('exp_qty', '20')
            ->assertSet('exp_amount', '100.00')
            ->assertSet('expAmountOverridden', false);
    }

    public function test_提交后按当前快捷按钮恢复预填便于连记(): void
    {
        Livewire::test(Ledger::class)
            ->assertSet('selectedQuickItem', 'rent')
            ->assertSet('exp_product', '房租')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RENT)
            ->set('exp_amount', '3000')
            ->call('submitExpense')
            ->assertHasNoErrors()
            ->assertSet('exp_product', '房租')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RENT)
            ->assertSet('expAmountOverridden', false);

        $this->assertDatabaseHas('purchase_records', [
            'category' => 'rent',
            'product_name' => '房租',
            'total' => '3000.00',
        ]);
    }

    // ===== 以下为 v1.5.0 T02（R1 / R2）追加用例；上方 v1.4 存量断言一字未改 =====

    public function test_R1_快捷项目以数据库为准且稳定键与带出规则不变(): void
    {
        $rent = QuickExpenseItem::where('item_key', 'rent')->firstOrFail();
        $rent->update(['name' => '月租', 'sort_order' => 99]);

        $component = Livewire::test(Ledger::class);
        $items = $component->instance()->quickItems();

        // 稳定键 rent 不变；显示名与排序来自数据库；product 由 category/name 派生。
        $this->assertArrayHasKey('rent', $items);
        $this->assertSame('月租', $items['rent']['label']);
        $this->assertSame('月租', $items['rent']['product']);
        $this->assertSame('rent', $items['rent']['category']);
        $this->assertSame('房租', $items['rent']['category_label']);
        $this->assertSame('rent', array_key_last($items));
        // 原料 / 其他仍需手填项目名；化学品保持入库标志与类别标签。
        $this->assertSame('', $items['chemical']['product']);
        $this->assertTrue($items['chemical']['inventory']);
        $this->assertSame('原材料化学品', $items['chemical']['category_label']);
        $this->assertSame('', $items['other']['product']);

        $component->assertSee('月租')
            ->assertSeeHtml("wire:click=\"selectQuickItem('rent')\"")
            ->assertDontSeeHtml('wire:click="openQuickItemManager"')
            ->assertSeeHtml('wire:click="openNewQuickItem"');
    }

    public function test_R1_快捷项目新增编辑停用删除只写新表且不影响历史记录(): void
    {
        // 造一条历史支出与库存：管理快捷项绝不能触碰它们。
        PurchaseRecord::create([
            'record_date' => '2026-08-02',
            'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '车费',
            'total' => '30.00',
        ]);
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->call('openQuickItemManager')
            ->assertSet('showQuickItemManager', true)
            ->set('qiName', '车费')
            ->set('qiCategory', PurchaseRecord::CATEGORY_RENT)
            ->set('qiInventory', true) // v5.8.0：勾选入库对所有类别生效 → 保存为入库
            ->set('qiIsActive', true)
            ->set('qiSortOrder', 9)
            ->call('saveQuickItem')
            ->assertHasNoErrors()
            ->assertSet('showQuickItemManager', false);

        $row = QuickExpenseItem::where('name', '车费')->firstOrFail();
        $this->assertSame('item_' . $row->id, $row->item_key);
        $this->assertTrue((bool) $row->inventory); // v5.8.0：勾选入库即按勾选值保存
        $this->assertTrue((bool) $row->is_active);
        $this->assertSame(9, (int) $row->sort_order);

        Livewire::test(Ledger::class)
            ->call('editQuickItem', $row->id)
            ->assertSet('qiName', '车费')
            ->set('qiName', '打车费')
            ->set('qiSortOrder', 1)
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        $row->refresh();
        $this->assertSame('打车费', $row->name);
        $this->assertSame('item_' . $row->id, $row->item_key); // 编辑不改稳定键
        $this->assertSame(1, (int) $row->sort_order);

        // 新项目按钮可点，带出规则与普通项默认数量 / 单位正确。
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $row->item_key)
            ->assertSet('exp_product', '打车费')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RENT)
            ->assertSet('exp_qty', '1')
            ->assertSet('exp_unit', '月');

        // 停用后按钮条不再显示该项，但数据库行还在（可再启用）。
        Livewire::test(Ledger::class)
            ->call('editQuickItem', $row->id)
            ->set('qiIsActive', false)
            ->call('saveQuickItem')
            ->assertHasNoErrors();
        $this->assertArrayNotHasKey($row->item_key, Livewire::test(Ledger::class)->instance()->quickItems());
        $this->assertDatabaseHas('quick_expense_items', ['id' => $row->id, 'is_active' => 0]);

        Livewire::test(Ledger::class)->call('deleteQuickItem', $row->id)->assertHasNoErrors();
        $this->assertDatabaseMissing('quick_expense_items', ['id' => $row->id]);
        // 历史支出与库存零变化。
        $this->assertDatabaseHas('purchase_records', ['product_name' => '车费', 'total' => '30.00']);
        $this->assertEquals('5.00', Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_R1_表空时回落配置清单并给出提示(): void
    {
        QuickExpenseItem::query()->delete();

        $component = Livewire::test(Ledger::class)
            ->assertSee('常用项目暂不可用，已显示默认清单')
            ->assertSeeHtml("wire:click=\"selectQuickItem('bucket')\"");

        $items = $component->instance()->quickItems();
        $this->assertSame('桶', $items['bucket']['label']);
        $this->assertCount(7, $items);
    }

    public function test_R1_原材料项目可勾入库且点击仍清空项目名(): void
    {
        Livewire::test(Ledger::class)
            ->call('openQuickItemManager')
            ->set('qiName', '盐酸')
            ->set('qiCategory', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('qiInventory', true)
            ->set('qiSortOrder', 8)
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        $row = QuickExpenseItem::where('name', '盐酸')->firstOrFail();
        $this->assertTrue((bool) $row->inventory);

        $component = Livewire::test(Ledger::class)
            ->call('selectQuickItem', $row->item_key)
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->assertSet('exp_product', '')
            ->assertSet('exp_unit', '公斤');
        $this->assertNull($component->instance()->exp_qty);
    }

    public function test_R2_日期默认今天可改且进存区间默认本月一号至今天(): void
    {
        Livewire::test(Ledger::class)
            ->assertSet('exp_date', now()->format('Y-m-d'))
            ->assertSet('stockFrom', now()->startOfMonth()->format('Y-m-d'))
            ->assertSet('stockTo', now()->format('Y-m-d'))
            ->assertSet('filterFrom', '')
            ->assertSet('filterTo', '')
            ->assertSeeHtml('wire:model="exp_date"')
            ->assertSeeHtml('wire:model.live="stockFrom"')
            ->assertSeeHtml('wire:model.live="stockTo"')
            ->set('exp_date', '2026-08-02')
            ->set('exp_product', '8月房租')
            ->set('exp_amount', '3000')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'record_date' => '2026-08-02 00:00:00',
            'product_name' => '8月房租',
            'total' => 3000,
        ]);
    }

    public function test_R2_进存日期区间空值与反向自动兜底且不影响导出口径(): void
    {
        $component = Livewire::test(Ledger::class);
        $instance = $component->instance();
        $instance->stockFrom = '';
        $instance->stockTo = '';
        $instance->normalizeStockRange();
        $this->assertSame(now()->startOfMonth()->format('Y-m-d'), $instance->stockFrom);
        $this->assertSame(now()->format('Y-m-d'), $instance->stockTo);

        $instance->stockFrom = '2026-09-20';
        $instance->stockTo = '2026-09-01';
        $instance->normalizeStockRange();
        $this->assertSame('2026-09-01', $instance->stockFrom);
        $this->assertSame('2026-09-20', $instance->stockTo);
        $this->assertSame('', $instance->filterFrom);
        $this->assertSame('', $instance->filterTo);
    }

    public function test_R2_普通项数量单位可填可存且金额口径不变(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'rent')
            ->assertSet('exp_qty', '1')
            ->assertSet('exp_unit', '月')
            ->set('exp_qty', '2')
            ->set('exp_unit', '桶')
            ->set('exp_product', '两桶水')
            ->set('exp_amount', '30')
            ->call('submitExpense')
            ->assertHasNoErrors();

        // v5.1.0 R1：数量/单位落库供明细展示；金额仍为用户填的 30，不按 2×单价计算。
        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '两桶水',
            'qty' => '2.00',
            'unit' => '桶',
            'unit_price' => '0.00',
            'total' => '30.00',
        ]);
        $this->assertSame(0, Inventory::count());
    }

    public function test_R2_化学品数量单位单价与金额反算不回归(): void
    {
        $component = Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->assertSet('exp_unit', '公斤');
        $this->assertNull($component->instance()->exp_qty);

        $component
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '5')
            ->assertSet('exp_amount', '50.00')
            ->set('exp_amount', '60')
            ->assertSet('expAmountOverridden', true)
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '硫酸',
            'qty' => '10.00',
            'unit' => 'kg',
            'total' => '60.00',
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_name' => '硫酸',
            'qty' => '10.00',
            'unit' => 'kg',
        ]);
    }

    // ===== 以下为 v1.5.0 T03（R4）追加用例；上方所有断言未改 =====

    public function test_R4_进出存按区间汇总归一品名且剩余取实时库存(): void
    {
        $within = now()->startOfMonth()->format('Y-m-d');
        $today = now()->format('Y-m-d');
        $outside = now()->subMonth()->format('Y-m-d');

        Inventory::create(['product_name' => '硫酸', 'qty' => 7, 'unit' => 'kg']);
        // 品名大小写与空格归一键相同，汇总到同一行；展示名取 inventories。
        PurchaseRecord::create(['record_date' => $within, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL, 'product_name' => '  硫酸 ', 'qty' => 10, 'unit' => 'kg', 'unit_price' => 1, 'total' => 10, 'affects_inventory' => true]);
        PurchaseRecord::create(['record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL, 'product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg', 'unit_price' => 1, 'total' => 5, 'affects_inventory' => true]);
        PurchaseRecord::create(['record_date' => $outside, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL, 'product_name' => '硫酸', 'qty' => 100, 'unit' => 'kg', 'unit_price' => 1, 'total' => 100, 'affects_inventory' => true]);
        ConsumptionRecord::create(['record_date' => $today, 'product_name' => '硫酸', 'qty' => 4, 'unit' => 'kg']);
        // 只有领料流水、无库存行的并集行仍出现，但不显示领料按钮。
        ConsumptionRecord::create(['record_date' => $today, 'product_name' => '盐酸', 'qty' => 2, 'unit' => 'L']);

        $rows = Livewire::test(Ledger::class)->instance()->stockRows();
        $byKey = [];
        foreach ($rows as $row) {
            $byKey[$row['key']] = $row;
        }

        $this->assertArrayHasKey('硫酸', $byKey);
        $this->assertSame('硫酸', $byKey['硫酸']['name']); // 展示名优先库存行，不回写历史记录
        $this->assertSame('kg', $byKey['硫酸']['unit']);
        $this->assertEquals(15.0, $byKey['硫酸']['in_qty']); // 区间内 10+5，区间外 100 排除
        $this->assertEquals(4.0, $byKey['硫酸']['out_qty']);
        $this->assertEquals(7.0, $byKey['硫酸']['remaining']); // 实时库存，不受区间影响
        $this->assertNotNull($byKey['硫酸']['inventory_id']);

        $this->assertArrayHasKey('盐酸', $byKey);
        $this->assertEquals(0.0, $byKey['盐酸']['in_qty']);
        $this->assertEquals(2.0, $byKey['盐酸']['out_qty']);
        $this->assertEquals(0.0, $byKey['盐酸']['remaining']);
        $this->assertNull($byKey['盐酸']['inventory_id']);
        // 历史 product_name 未被归一化回写。
        $this->assertEquals(1, PurchaseRecord::where('product_name', '  硫酸 ')->count());
    }

    public function test_R4_每行快速领料走原扣库逻辑且历史回滚不回归(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->call('openQuickConsumption', $inv->id)
            ->assertSet('showQuickConsumeModal', true)
            ->assertSet('con_date', now()->format('Y-m-d'))
            ->set('quickConsumeQty', '3')
            ->set('quickConsumeRemark', '车间领用')
            ->call('submitQuickConsumption')
            ->assertHasNoErrors()
            ->assertSet('showQuickConsumeModal', false);

        $this->assertEquals('7.00', Inventory::findOrFail($inv->id)->qty);
        $this->assertDatabaseHas('consumption_records', [
            'product_name' => '硫酸',
            'qty' => '3.00',
            'unit' => 'kg',
            'remark' => '车间领用',
        ]);

        $record = ConsumptionRecord::firstOrFail();
        $rows = Livewire::test(Ledger::class)->instance()->stockRows();
        $sulfate = collect($rows)->firstWhere('key', '硫酸');
        $this->assertEquals(3.0, $sulfate['out_qty']);

        // 删除消耗仍走原 deleteConsumption()：库存加回。
        Livewire::test(Ledger::class)->call('deleteConsumption', $record->id)->assertHasNoErrors();
        $this->assertEquals('10.00', Inventory::findOrFail($inv->id)->qty);
        $this->assertSame(0, ConsumptionRecord::count());
    }

    public function test_R4_快速领料超库存沿用核心拦截且弹层保留错误(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->call('openQuickConsumption', $inv->id)
            ->set('quickConsumeQty', '6')
            ->call('submitQuickConsumption')
            ->assertHasErrors('con_qty')
            ->assertSet('showQuickConsumeModal', true);

        $this->assertEquals('5.00', Inventory::findOrFail($inv->id)->qty);
        $this->assertSame(0, ConsumptionRecord::count());

        Livewire::test(Ledger::class)
            ->call('openQuickConsumption', $inv->id)
            ->set('quickConsumeQty', '2')
            ->call('submitQuickConsumption')
            ->assertHasNoErrors()
            ->assertSet('showQuickConsumeModal', false);

        $this->assertEquals('3.00', Inventory::findOrFail($inv->id)->qty);
        $this->assertEquals('2.00', ConsumptionRecord::firstOrFail()->qty);
    }
}
