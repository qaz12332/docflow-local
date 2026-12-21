<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Livewire\Mobile\Home;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.12.0：支出编辑弹层「入库」勾选框（所有类别可勾/取消）。
 *
 * affects_inventory 是库存联动的唯一依据：原材料也能取消入库，非原材料也能勾上入库；
 * 保存自动修正库存差额，删除回滚同样只看 flag。
 */
class LedgerEditInventoryCheckboxTest extends TestCase
{
    use RefreshDatabase;

    private function rawRec(bool $affects, string $name = '硫酸', float $qty = 5, float $price = 2): PurchaseRecord
    {
        return PurchaseRecord::create([
            'record_date' => now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => $name,
            'qty' => $qty,
            'unit' => 'kg',
            'unit_price' => $price,
            'total' => $qty * $price,
            'affects_inventory' => $affects,
        ]);
    }

    public function test_编辑弹层显示勾选框并按当前flag回填(): void
    {
        $source = (string) file_get_contents(resource_path('views/livewire/ledger/index.blade.php'));
        $this->assertStringContainsString('wire:model.live="edit_exp_inventory"', $source);
        $this->assertStringContainsString('入库（勾选后自动增加库存；取消后从库存扣除）', $source);

        $raw = $this->rawRec(true);
        $rentNo = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '房租', 'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 100,
            'affects_inventory' => false,
        ]);
        $packageYes = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_PACKAGE,
            'product_name' => '包装盒', 'qty' => 2, 'unit' => '箱', 'unit_price' => 0, 'total' => 20,
            'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->assertSet('edit_exp_inventory', true)
            ->assertSee('入库（勾选后自动增加库存；取消后从库存扣除）');

        Livewire::test(Ledger::class)->call('openEditExpense', $rentNo->id)
            ->assertSet('edit_exp_inventory', false);
        Livewire::test(Ledger::class)->call('openEditExpense', $packageYes->id)
            ->assertSet('edit_exp_inventory', true);
    }

    public function test_原材料取消勾选后保存_库存回滚清理且不再被当入库记录(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $rec = $this->rawRec(true);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->assertSet('edit_exp_inventory', true)
            ->set('edit_exp_inventory', false)
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame('raw_material', $rec->category, '类别仍是原材料，只是取消了入库');
        $this->assertFalse((bool) $rec->affects_inventory);
        // 5 - 5 = 0 且无其它引用 → 空库存行清理
        $this->assertDatabaseMissing('inventories', ['id' => $inv->id]);

        // scope 唯一依据 flag：raw 且 false 不再命中
        $this->assertSame(0, PurchaseRecord::query()->inventoryAffecting()->whereKey($rec->id)->count());
        $this->assertNull(collect(Livewire::test(Ledger::class)->instance()->stockRows())->firstWhere('key', '硫酸'));
        $homeHtml = (string) Livewire::test(Home::class)->call('toggleStockCard')->html();
        $this->assertStringNotContainsString('硫酸', $homeHtml, '首页库存速览也不显示已取消入库的品名');

        // 删除不再二次回滚库存（不报错、库存仍为空）
        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);
        $this->assertSame(0, Inventory::where('product_name', '硫酸')->count());
    }

    public function test_非原材料勾选入库后保存加库存_再取消后回滚(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '房租', 'qty' => 2, 'unit' => '月', 'unit_price' => 0, 'total' => 200,
            'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_inventory', true)
            ->call('saveEditExpense')
            ->assertHasNoErrors()
            ->assertSee('已修改支出记录（库存已更新）');

        $this->assertTrue((bool) $rec->fresh()->affects_inventory);
        $this->assertEquals(2, (float) Inventory::where('product_name', '房租')->first()->qty);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_inventory', false)
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertFalse((bool) $rec->fresh()->affects_inventory);
        $this->assertDatabaseMissing('inventories', ['product_name' => '房租']);
    }

    public function test_原材料保持勾选改数量与品名时库存正确修正(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $rec = $this->rawRec(true);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '8')
            ->set('edit_exp_product', '盐酸')
            ->assertSet('edit_exp_inventory', true, '改数量/品名不应改变勾选')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertTrue((bool) $rec->fresh()->affects_inventory);
        $this->assertEquals(5, (float) Inventory::where('product_name', '硫酸')->first()->qty, '旧库存 10-5');
        $this->assertEquals(8, (float) Inventory::where('product_name', '盐酸')->first()->qty, '新库存 +8');
    }

    public function test_切换类别按默认值重置勾选框且仍可手动改(): void
    {
        $rec = $this->rawRec(true);

        $component = Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->assertSet('edit_exp_inventory', true)
            ->set('edit_exp_category', 'rent')
            ->assertSet('edit_exp_inventory', false, '切到非原材料 → 默认不入库')
            ->set('edit_exp_inventory', true)
            ->assertSet('edit_exp_inventory', true, '用户仍可手动勾上')
            ->set('edit_exp_category', 'raw_material')
            ->assertSet('edit_exp_inventory', true, '切回原材料 → 默认入库');

        $component->call('closeEditExpenseModal')->assertSet('edit_exp_inventory', false, '关闭弹层应重置');
    }

    public function test_删除原始材料但已取消入库时不回滚库存(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 7, 'unit' => 'kg']);
        $rec = $this->rawRec(false, '硫酸', 3, 2);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertDatabaseHas('inventories', ['id' => $inv->id]);
        $this->assertEquals(7, (float) Inventory::find($inv->id)->qty, '未入库记录删除不应扣库存');
    }

    public function test_原材料未入库记录保存时不会回滚无关库存(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 7, 'unit' => 'kg']);
        $rec = $this->rawRec(false, '硫酸', 3, 2);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->assertSet('edit_exp_inventory', false)
            ->set('edit_exp_remark', '仍不入库')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertFalse((bool) $rec->fresh()->affects_inventory);
        $this->assertSame('仍不入库', $rec->fresh()->remark);
        $this->assertEquals(7, (float) Inventory::find($inv->id)->qty, '未入库记录保存不应扣库存');
    }

    public function test_取消勾选后原有校验仍生效(): void
    {
        $rec = $this->rawRec(true);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_inventory', false)
            ->set('edit_exp_qty', '-1')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_qty');

        $nonRaw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '房租', 'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 100,
            'affects_inventory' => false,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $nonRaw->id)
            ->set('edit_exp_inventory', true)
            ->set('edit_exp_product', '')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_product');
    }
}
