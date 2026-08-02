<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\ConsumptionRecord;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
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
            'qty' => '0.00',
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

    public function test_删除原材料采购_回滚库存(): void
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
        $this->assertEquals('0.00', Inventory::where('product_name', '硫酸')->first()->qty);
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
}
