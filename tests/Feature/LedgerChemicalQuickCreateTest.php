<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use App\Models\QuickExpenseItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v2.6.0 回归：记账支出页「化学品 / 日常项目」分组旁的快捷新建按钮。
 *
 * 本轮是纯 UI 增量：按钮复用既有抽屉与保存流程，记账/库存/财务口径一律不改。
 */
class LedgerChemicalQuickCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_v3首页只保留统一新建项目按钮且化学品快捷入口已移除(): void
    {
        $html = Livewire::test(Ledger::class)
            ->assertSee('化学品')
            ->assertSee('日常项目')
            ->assertDontSeeHtml('wire:click="openNewChemicalItem"')
            ->assertSeeHtml('wire:click="openNewQuickItem"')
            ->assertDontSee('新建化学品')
            ->assertSee('新建项目')
            ->assertDontSee('新建常用项目')
            ->assertDontSee('新建日常项目')
            ->html();

        $this->assertStringNotContainsString('openNewChemicalItem', $html, 'v3.0.0 起记账页不得再出现化学品快捷新建按钮');
        $this->assertStringNotContainsString('openNewDailyItem', $html, '不得残留日常项目新建入口');

        $chemicalTitle = strpos($html, '>化学品<');
        $chemicalItem = strpos($html, "wire:click=\"selectQuickItem('chemical')\"");
        $this->assertNotFalse($chemicalTitle);
        $this->assertNotFalse($chemicalItem);
        $this->assertLessThan(
            strpos($html, 'wire:click="openNewQuickItem"'),
            $chemicalItem,
            '统一「＋新建项目」按钮仍放在分组项目之后'
        );
    }

    public function test_点击新建化学品打开抽屉并预选原材料化学品且强制新增态(): void
    {
        $row = QuickExpenseItem::where('item_key', 'rent')->firstOrFail();

        Livewire::test(Ledger::class)
            ->call('editQuickItem', $row->id)
            ->assertSet('qiEditingId', $row->id)
            ->assertSet('qiCategory', PurchaseRecord::CATEGORY_RENT)
            ->call('openNewChemicalItem')
            ->assertSet('showQuickItemManager', true)
            ->assertSet('qiEditingId', null)
            ->assertSet('qiName', '')
            ->assertSet('qiCategory', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->assertSet('qiInventory', true)
            ->assertSet('qiIsActive', true)
            ->assertSee('新增项目');
    }

    public function test_从化学品快捷入口新建的项目落在化学品分组并可直接选用(): void
    {
        $component = Livewire::test(Ledger::class)
            ->call('openNewChemicalItem')
            ->set('qiName', '硫酸镍')
            ->call('saveQuickItem')
            ->assertHasNoErrors()
            ->assertSet('showQuickItemManager', false);

        $row = QuickExpenseItem::where('name', '硫酸镍')->firstOrFail();
        $this->assertSame('item_' . $row->id, $row->item_key);
        $this->assertSame(PurchaseRecord::CATEGORY_RAW_MATERIAL, $row->category);
        $this->assertTrue((bool) $row->inventory);

        $items = $component->instance()->quickItems();
        $this->assertArrayHasKey($row->item_key, $items);
        $this->assertSame(PurchaseRecord::CATEGORY_RAW_MATERIAL, $items[$row->item_key]['category']);
        $this->assertSame('原材料化学品', $items[$row->item_key]['category_label']);

        $component->assertSee('硫酸镍')
            ->assertSeeHtml("wire:click=\"selectQuickItem('{$row->item_key}')\"")
            ->call('selectQuickItem', $row->item_key)
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->assertSet('exp_product', '');
    }

    public function test_日常类别仍可通过统一新建入口创建且白名单未变(): void
    {
        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->assertSet('showQuickItemManager', true)
            ->set('qiName', '打印纸')
            ->set('qiCategory', PurchaseRecord::CATEGORY_DAILY)
            ->set('qiInventory', false)
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('quick_expense_items', [
            'name' => '打印纸',
            'category' => PurchaseRecord::CATEGORY_DAILY,
            'inventory' => 0,
        ]);
        $this->assertArrayHasKey(PurchaseRecord::CATEGORY_DAILY, PurchaseRecord::$creatableCategories);
    }

    public function test_原有统一新建按钮仍工作且类别白名单未变(): void
    {
        $row = QuickExpenseItem::where('item_key', 'rent')->firstOrFail();

        Livewire::test(Ledger::class)
            ->call('editQuickItem', $row->id)
            ->call('openNewQuickItem')
            ->assertSet('showQuickItemManager', true)
            ->assertSet('qiEditingId', null)
            ->assertSet('qiName', '')
            ->assertSet('qiCategory', PurchaseRecord::CATEGORY_OTHER)
            ->assertSet('qiInventory', false);

        $this->assertCount(8, PurchaseRecord::$creatableCategories);
        $this->assertArrayHasKey(PurchaseRecord::CATEGORY_RAW_MATERIAL, PurchaseRecord::$creatableCategories);
        $this->assertArrayHasKey(PurchaseRecord::CATEGORY_DAILY, PurchaseRecord::$creatableCategories);
    }

    public function test_快捷新建化学品不触碰历史记账与库存数据(): void
    {
        PurchaseRecord::create([
            'record_date' => '2026-08-02',
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸',
            'qty' => 5,
            'unit' => 'kg',
            'price' => '10.00',
            'total' => '50.00',
        ]);
        Inventory::create(['product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg']);

        $purchaseCount = PurchaseRecord::count();
        $inventoryCount = Inventory::count();

        Livewire::test(Ledger::class)
            ->call('openNewChemicalItem')
            ->set('qiName', '盐酸')
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        $this->assertSame($purchaseCount, PurchaseRecord::count());
        $this->assertSame($inventoryCount, Inventory::count());
        $this->assertDatabaseHas('purchase_records', ['product_name' => '硫酸', 'total' => '50.00']);
        $this->assertEquals('5.00', Inventory::where('product_name', '硫酸')->first()->qty);
    }

    public function test_既有化学品支出流程未受影响(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', '硫酸镍')
            ->set('exp_qty', '3')
            ->set('exp_unit', '公斤')
            ->set('exp_price', '20')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '硫酸镍',
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'unit' => '公斤',
            'total' => '60.00',
        ]);
        $this->assertEquals('3.00', Inventory::where('product_name', '硫酸镍')->first()->qty);
    }
}
