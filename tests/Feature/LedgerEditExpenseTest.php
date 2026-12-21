<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\ConsumptionRecord;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.11.0：支出明细「编辑」——全字段弹层编辑 + 保存自动修正库存。
 */
class LedgerEditExpenseTest extends TestCase
{
    use RefreshDatabase;

    private function rawRec(array $attrs = []): PurchaseRecord
    {
        return PurchaseRecord::create(array_merge([
            'record_date' => now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸',
            'qty' => 5,
            'unit' => 'kg',
            'unit_price' => 2,
            'total' => 10,
            'affects_inventory' => true,
        ], $attrs));
    }

    private function nonRawRec(array $attrs = []): PurchaseRecord
    {
        return PurchaseRecord::create(array_merge([
            'record_date' => now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '房租',
            'qty' => 1,
            'unit' => '月',
            'unit_price' => 0,
            'total' => 300,
        ], $attrs));
    }

    public function test_支出明细行含编辑按钮_手机桌面同一动作区(): void
    {
        $rec = $this->nonRawRec();

        $source = (string) file_get_contents(resource_path('views/livewire/ledger/index.blade.php'));
        $this->assertStringContainsString('wire:click="openEditExpense({{ $e->id }})"', $source);
        $this->assertStringContainsString('aria-label="编辑记录"', $source);
        // 编辑按钮在删除按钮之前
        $this->assertLessThan(
            strpos($source, 'deleteExpense({{ $e->id }})'),
            strpos($source, 'openEditExpense({{ $e->id }})'),
            '编辑按钮应排在删除按钮之前'
        );

        $html = Livewire::test(Ledger::class)->html();
        $this->assertStringContainsString('wire:click="openEditExpense(' . $rec->id . ')"', $html);
        $this->assertStringContainsString('aria-label="编辑记录"', $html);
    }

    public function test_打开弹层回填字段_原材料与非原材料(): void
    {
        $raw = $this->rawRec(['record_date' => '2026-12-05', 'remark' => '原料备注']);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->assertSet('showEditExpenseModal', true)
            ->assertSet('editExpenseId', $raw->id)
            ->assertSet('edit_exp_date', '2026-12-05')
            ->assertSet('edit_exp_category', 'raw_material')
            ->assertSet('edit_exp_product', '硫酸')
            ->assertSet('edit_exp_qty', '5.00')
            ->assertSet('edit_exp_unit', 'kg')
            ->assertSet('edit_exp_price', '2.00')
            ->assertSet('edit_exp_amount', '10.00')
            ->assertSet('edit_exp_remark', '原料备注')
            ->assertSet('editExpAmountOverridden', false)
            ->assertSee('编辑支出记录');

        $non = $this->nonRawRec(['product_name' => '房租', 'qty' => 1, 'unit' => '月', 'total' => 300]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $non->id)
            ->assertSet('showEditExpenseModal', true)
            ->assertSet('edit_exp_category', 'rent')
            ->assertSet('edit_exp_product', '房租')
            ->assertSet('edit_exp_amount', '300.00');
    }

    public function test_非原材料全字段编辑成功且不动库存(): void
    {
        $rec = $this->nonRawRec();

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_date', '2026-12-06')
            ->set('edit_exp_product', '新房租')
            ->set('edit_exp_qty', '2')
            ->set('edit_exp_unit', '月')
            ->set('edit_exp_amount', '350')
            ->set('edit_exp_remark', '改过了')
            ->call('saveEditExpense')
            ->assertHasNoErrors()
            ->assertSet('showEditExpenseModal', false)
            ->assertSee('已修改支出记录')
            ->assertDontSee('（库存已更新）');

        $rec->refresh();
        $this->assertSame('2026-12-06', $rec->record_date?->format('Y-m-d'));
        $this->assertSame('新房租', $rec->product_name);
        $this->assertEquals(2, (float) $rec->qty);
        $this->assertSame('月', $rec->unit);
        $this->assertEquals(0, (float) $rec->unit_price);
        $this->assertEquals(350, (float) $rec->total);
        $this->assertSame('改过了', $rec->remark);
        $this->assertSame(0, Inventory::count());

        // 0 元可保存
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_amount', '0')
            ->call('saveEditExpense')
            ->assertHasNoErrors();
        $this->assertEquals(0, (float) $rec->fresh()->total);
    }

    public function test_非原材料编辑校验_负金额空品名与非法类别(): void
    {
        $rec = $this->nonRawRec();

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_amount', '-5')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_amount');

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_product', '')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_product');

        // 历史旧码 utilities 不对普通记录开放
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_category', 'utilities')
            ->call('saveEditExpense')
            ->assertHasErrors('edit_exp_category');

        $this->assertSame('房租', $rec->fresh()->product_name, '校验失败不应改数据');
        $this->assertSame(300.0, (float) $rec->fresh()->total);
    }

    public function test_历史类别记录仍保留原类别可保存(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_UTILITIES,
            'product_name' => '水电', 'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 30,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->assertSet('edit_exp_category', 'utilities')
            ->set('edit_exp_amount', '35')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertSame('utilities', $rec->fresh()->category);
        $this->assertEquals(35, (float) $rec->fresh()->total);
    }

    public function test_原材料改数量与单价_总价与库存差额正确(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $rec = $this->rawRec(['qty' => 5, 'unit_price' => 2, 'total' => 10]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '8')
            ->set('edit_exp_price', '3')
            ->assertSet('edit_exp_amount', '24.00')
            ->call('saveEditExpense')
            ->assertHasNoErrors()
            ->assertSet('showEditExpenseModal', false)
            ->assertSee('已修改支出记录（库存已更新）');

        $rec->refresh();
        $this->assertEquals(8, (float) $rec->qty);
        $this->assertEquals(3, (float) $rec->unit_price);
        $this->assertEquals(24, (float) $rec->total);
        // 10 - 5（回滚旧）+ 8（加新）= 13
        $this->assertEquals(13, (float) Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_原材料手改金额反算单价(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $rec = $this->rawRec(['qty' => 5, 'unit_price' => 2, 'total' => 10]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '2')
            ->set('edit_exp_amount', '99')
            ->assertSet('editExpAmountOverridden', true)
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertEquals(99, (float) $rec->total);
        $this->assertEqualsWithDelta(49.5, (float) $rec->unit_price, 0.0001);
        // 5 - 5 + 2 = 2
        $this->assertEquals(2, (float) Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_原材料换品名_旧库存归零清理且新库存增加(): void
    {
        $old = Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        $rec = $this->rawRec(['qty' => 5, 'unit' => 'kg', 'unit_price' => 2, 'total' => 10]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_product', '盐酸')
            ->set('edit_exp_unit', '桶')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('inventories', ['id' => $old->id]);
        $inv = Inventory::where('product_name', '盐酸')->firstOrFail();
        $this->assertEquals(5, (float) $inv->qty);
        $this->assertSame('桶', $inv->unit);

        // 进出存随新库存刷新
        $rows = collect(Livewire::test(Ledger::class)->instance()->stockRows());
        $this->assertNotNull($rows->firstWhere('key', '盐酸'));
        $this->assertNull($rows->firstWhere('key', '硫酸'));
    }

    public function test_旧库存归零但有领料引用时不删除库存行(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);
        ConsumptionRecord::create([
            'record_date' => now()->toDateString(), 'product_name' => '硫酸', 'qty' => 1, 'unit' => 'kg',
        ]);
        $rec = $this->rawRec(['qty' => 5]);

        // raw → 非原材料（不再入库）+ 换品名
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_category', 'rent')
            ->set('edit_exp_product', '房租')
            ->set('edit_exp_qty', '1')
            ->set('edit_exp_unit', '月')
            ->set('edit_exp_amount', '100')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        // 归零但仍有领料引用 → 库存行保留，数量 0
        $this->assertDatabaseHas('inventories', ['id' => $inv->id]);
        $this->assertEquals(0, (float) Inventory::find($inv->id)->qty);

        $rec->refresh();
        $this->assertSame('rent', $rec->category);
        $this->assertFalse((bool) $rec->affects_inventory);
        $this->assertEquals(0, (float) $rec->unit_price);
        $this->assertEquals(100, (float) $rec->total);
    }

    public function test_非原材料已入库记录改数量与换品名库存正确调整(): void
    {
        Inventory::create(['product_name' => '包装盒', 'qty' => 3, 'unit' => '箱']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_PACKAGE,
            'product_name' => '包装盒', 'qty' => 3, 'unit' => '箱', 'unit_price' => 0, 'total' => 30,
            'affects_inventory' => true,
        ]);

        // 改数量 3 → 5
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_qty', '5')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertEquals(5, (float) Inventory::where('product_name', '包装盒')->first()->qty);
        $this->assertTrue((bool) $rec->fresh()->affects_inventory);
        $this->assertEquals(0, (float) $rec->fresh()->unit_price);

        // 换品名 → 旧库存归零清理，新库存 5
        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_product', '包装袋')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('inventories', ['product_name' => '包装盒']);
        $this->assertEquals(5, (float) Inventory::where('product_name', '包装袋')->first()->qty);
    }

    public function test_类别互转_原材料改非原材料回滚库存并停入库(): void
    {
        $inv = Inventory::create(['product_name' => '硝酸', 'qty' => 4, 'unit' => 'kg']);
        $raw = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硝酸', 'qty' => 4, 'unit' => 'kg', 'unit_price' => 1, 'total' => 4,
            'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $raw->id)
            ->set('edit_exp_category', 'rent')
            ->set('edit_exp_product', '房租')
            ->set('edit_exp_qty', '1')
            ->set('edit_exp_unit', '月')
            ->set('edit_exp_amount', '200')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $raw->refresh();
        $this->assertSame('rent', $raw->category);
        $this->assertFalse((bool) $raw->affects_inventory);
        $this->assertEquals(0, (float) $raw->unit_price);
        $this->assertEquals(200, (float) $raw->total);
        $this->assertDatabaseMissing('inventories', ['id' => $inv->id]);
    }

    public function test_类别互转_非入库非原材料改原材料开始入库(): void
    {
        $rent = $this->nonRawRec(['product_name' => '物业费', 'total' => 100]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rent->id)
            ->set('edit_exp_category', 'raw_material')
            ->set('edit_exp_product', '氢氧化钠')
            ->set('edit_exp_qty', '2')
            ->set('edit_exp_price', '3')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rent->refresh();
        $this->assertSame('raw_material', $rent->category);
        $this->assertTrue((bool) $rent->affects_inventory);
        $this->assertEquals(6, (float) $rent->total);
        $this->assertEquals(2, (float) Inventory::where('product_name', '氢氧化钠')->first()->qty);
    }

    public function test_类别互转_非原材料已入库改原材料保持入库(): void
    {
        Inventory::create(['product_name' => '包装盒', 'qty' => 3, 'unit' => '箱']);
        $rec = PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_PACKAGE,
            'product_name' => '包装盒', 'qty' => 3, 'unit' => '箱', 'unit_price' => 0, 'total' => 30,
            'affects_inventory' => true,
        ]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_category', 'raw_material')
            ->set('edit_exp_qty', '4')
            ->set('edit_exp_price', '5')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame('raw_material', $rec->category);
        $this->assertTrue((bool) $rec->affects_inventory);
        $this->assertEquals(20, (float) $rec->total);
        // 3 - 3 + 4 = 4
        $this->assertEquals(4, (float) Inventory::where('product_name', '包装盒')->first()->qty);
    }

    public function test_只改日期与备注库存不变(): void
    {
        Inventory::create(['product_name' => '硫酸', 'qty' => 10, 'unit' => 'kg']);
        $rec = $this->rawRec(['qty' => 5, 'unit_price' => 2, 'total' => 10]);

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_date', '2026-12-07')
            ->set('edit_exp_remark', '仅改备注')
            ->call('saveEditExpense')
            ->assertHasNoErrors();

        $rec->refresh();
        $this->assertSame('2026-12-07', $rec->record_date?->format('Y-m-d'));
        $this->assertSame('仅改备注', $rec->remark);
        $this->assertEquals(10, (float) Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_关闭弹层不修改数据与删除仍正常(): void
    {
        $rec = $this->nonRawRec();
        $beforeName = $rec->product_name;

        Livewire::test(Ledger::class)
            ->call('openEditExpense', $rec->id)
            ->set('edit_exp_product', '改了但取消')
            ->call('closeEditExpenseModal')
            ->assertSet('showEditExpenseModal', false)
            ->assertSet('editExpenseId', null);

        $this->assertSame($beforeName, $rec->fresh()->product_name);

        // 删除按钮仍正常
        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);
        $this->assertSame(0, PurchaseRecord::count());
    }
}
