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
 * v5.8.0：记账入库对所有类别生效 + 支出明细日期/类别筛选（保留最近 50 条上限并显示总条数）。
 *
 * 口径：
 * - 常用项目勾了「入库」→ 用该项目记支出时自动加库存（数量 > 0 才加），删除该支出时自动回滚；
 * - 原材料化学品（raw_material）恒入库，不受勾选影响；
 * - 未勾选的非原材料支出不加库存、删除也不回滚库存；
 * - 进 / 出 / 存与进货明细含所有入库记录（不再只认原材料）。
 */
class LedgerInventoryAllCategoriesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 通过「＋新建项目」抽屉创建常用项目并返回数据库行。
     */
    private function makeQuickItem(string $name, string $category, bool $inventory): QuickExpenseItem
    {
        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->set('qiName', $name)
            ->set('qiCategory', $category)
            ->set('qiInventory', $inventory)
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        return QuickExpenseItem::where('name', $name)->firstOrFail();
    }

    /**
     * 把 StreamedResponse 的 CSV 内容取出为字符串。
     */
    private function csvFrom($response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /** 1) 非原材料勾选入库 → 保存 inventory=1；选中带出 exp_inventory；记支出加库存、写 affects_inventory=1、消息含「库存已更新」。 */
    public function test_非原材料勾选入库后记支出自动加库存(): void
    {
        $item = $this->makeQuickItem('包装盒', PurchaseRecord::CATEGORY_PACKAGE, true);
        $this->assertTrue((bool) $item->inventory);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_PACKAGE)
            ->assertSet('exp_inventory', true)
            ->assertSet('exp_product', '包装盒')
            ->set('exp_qty', '3')
            ->set('exp_unit', '箱')
            ->set('exp_amount', '30')
            ->call('submitExpense')
            ->assertHasNoErrors()
            ->assertSee('库存已更新');

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '包装盒',
            'category' => 'package',
            'qty' => '3.00',
            'unit' => '箱',
            'total' => '30.00',
            'affects_inventory' => 1,
        ]);

        $inv = Inventory::where('product_name', '包装盒')->firstOrFail();
        $this->assertEquals(3, (float) $inv->qty);
        $this->assertSame('箱', $inv->unit);
    }

    /** 2) 非原材料不勾入库 → 保存 inventory=0；记支出不加库存、affects_inventory=0、消息不含「库存已更新」。 */
    public function test_非原材料不勾入库记支出不加库存(): void
    {
        $item = $this->makeQuickItem('包装盒', PurchaseRecord::CATEGORY_PACKAGE, false);
        $this->assertFalse((bool) $item->inventory);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->assertSet('exp_inventory', false)
            ->set('exp_qty', '3')
            ->set('exp_unit', '箱')
            ->set('exp_amount', '30')
            ->call('submitExpense')
            ->assertHasNoErrors()
            ->assertDontSee('库存已更新');

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '包装盒',
            'category' => 'package',
            'affects_inventory' => 0,
        ]);
        $this->assertSame(0, Inventory::count());
    }

    /** 3) 删除非原材料入库记录 → 库存回滚；归零且无引用时空库存行被清理。 */
    public function test_删除非原材料入库记录回滚库存并清理空行(): void
    {
        $item = $this->makeQuickItem('包装盒', PurchaseRecord::CATEGORY_PACKAGE, true);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '4')
            ->set('exp_unit', '箱')
            ->set('exp_amount', '40')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $inv = Inventory::where('product_name', '包装盒')->firstOrFail();
        $this->assertEquals(4, (float) $inv->qty);

        $rec = PurchaseRecord::where('product_name', '包装盒')->firstOrFail();
        $this->assertTrue((bool) $rec->affects_inventory);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertSame(0, PurchaseRecord::count());
        $this->assertDatabaseMissing('inventories', ['product_name' => '包装盒']);
    }

    /** 4) stockRows() 含该非原材料库存行（in_qty/remaining 正确），stockDetailRows() 展开明细含该进货记录。 */
    public function test_进出存与明细包含非原材料入库记录(): void
    {
        $item = $this->makeQuickItem('包装盒', PurchaseRecord::CATEGORY_PACKAGE, true);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '4')
            ->set('exp_unit', '箱')
            ->set('exp_amount', '40')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $component = Livewire::test(Ledger::class);
        $row = collect($component->instance()->stockRows())->firstWhere('key', '包装盒');
        $this->assertNotNull($row, '非原材料入库记录应出现在进出存');
        $this->assertEquals(4, (float) $row['in_qty']);
        $this->assertEquals(4, (float) $row['remaining']);
        $this->assertSame('箱', $row['unit']);

        $component->call('toggleStockDetail', '包装盒');
        $detail = $component->instance()->stockDetailRows();
        $this->assertCount(1, $detail['purchase']);
        $this->assertEquals(4, (float) $detail['purchase'][0]['qty']);
    }

    /** 5) 原材料项目即使保存时不勾也强制入库；原材料支出仍入库且消息保持「已登记原材料采购（库存已更新）」。 */
    public function test_原材料即使保存时不勾入库也固定入库(): void
    {
        $item = $this->makeQuickItem('硫酸', PurchaseRecord::CATEGORY_RAW_MATERIAL, false);
        $this->assertTrue((bool) $item->inventory);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->assertSet('exp_inventory', true)
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '5')
            ->call('submitExpense')
            ->assertHasNoErrors()
            ->assertSee('已登记原材料采购（库存已更新）');

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '硫酸',
            'category' => 'raw_material',
            'affects_inventory' => 1,
        ]);
        $inv = Inventory::where('product_name', '硫酸')->firstOrFail();
        $this->assertEquals(10, (float) $inv->qty);
    }

    /** 6a) filterCategory 过滤支出明细与 CSV 导出；filterFrom/filterTo 组合生效；清空恢复。 */
    public function test_支出明细按类别与日期筛选并同步CSV导出(): void
    {
        $today = now()->toDateString();
        $old = now()->subDays(10)->toDateString();

        foreach (range(1, 3) as $i) {
            PurchaseRecord::create([
                'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_PACKAGE,
                'product_name' => '包材' . $i, 'qty' => 1, 'unit' => '个',
                'unit_price' => 0, 'total' => '10.00',
            ]);
        }
        foreach (range(1, 2) as $i) {
            PurchaseRecord::create([
                'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RENT,
                'product_name' => '房租' . $i, 'qty' => 1, 'unit' => '月',
                'unit_price' => 0, 'total' => '20.00',
            ]);
        }
        PurchaseRecord::create([
            'record_date' => $old, 'category' => PurchaseRecord::CATEGORY_PACKAGE,
            'product_name' => '旧包材', 'qty' => 1, 'unit' => '个',
            'unit_price' => 0, 'total' => '5.00',
        ]);

        $component = Livewire::test(Ledger::class);
        $this->assertSame(6, (int) $component->viewData('expensesTotal'));
        $component->assertSee('共 6 条');

        // 类别筛选：package 4 条，且不再显示房租
        $component->set('filterCategory', PurchaseRecord::CATEGORY_PACKAGE)
            ->assertSet('filterCategory', 'package')
            ->assertSee('共 4 条')
            ->assertSee('包材1')
            ->assertSee('旧包材')
            ->assertDontSee('房租1');

        $this->assertCount(4, $component->viewData('expenses'));
        $this->assertSame(4, (int) $component->viewData('expensesTotal'));

        // CSV 导出同样应用类别筛选
        $csv = $this->csvFrom($component->instance()->exportExpenseCsv());
        $this->assertStringContainsString('包材1', $csv);
        $this->assertStringNotContainsString('房租1', $csv);

        // 日期 + 类别组合：today + package = 3 条
        $component->set('filterFrom', $today)
            ->assertSee('共 3 条')
            ->assertDontSee('旧包材');

        // 清空筛选恢复全部 6 条
        $component->set('filterFrom', '')
            ->set('filterCategory', '')
            ->assertSet('filterCategory', '')
            ->assertSet('filterFrom', '')
            ->assertSee('共 6 条')
            ->assertSee('房租1');
    }

    /** 6c) filterTo 端点日包含当天（明细列表与 CSV 导出都含）；filterTo=昨天 不含今天记录。 */
    public function test_filterTo端点日包含当天记录(): void
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        PurchaseRecord::create([
            'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '今天的支出', 'qty' => 1, 'unit' => '月',
            'unit_price' => 0, 'total' => '100.00',
        ]);
        PurchaseRecord::create([
            'record_date' => $yesterday, 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '昨天的支出', 'qty' => 1, 'unit' => '月',
            'unit_price' => 0, 'total' => '50.00',
        ]);

        // filterTo=今天：今天与昨天记录都应包含（上界补 23:59:59，不漏当天）
        $component = Livewire::test(Ledger::class)->set('filterTo', $today);
        $this->assertSame(2, (int) $component->viewData('expensesTotal'));
        $names = collect($component->viewData('expenses'))->pluck('product_name')->all();
        $this->assertContains('今天的支出', $names);
        $this->assertContains('昨天的支出', $names);
        $component->assertSee('今天的支出');

        $csv = $this->csvFrom($component->instance()->exportExpenseCsv());
        $this->assertStringContainsString('今天的支出', $csv);
        $this->assertStringContainsString('昨天的支出', $csv);

        // filterTo=昨天：只含昨天，今天的记录不出现（列表与 CSV 一致）
        $component->set('filterTo', $yesterday)
            ->assertSee('昨天的支出')
            ->assertDontSee('今天的支出');

        $namesYesterday = collect($component->viewData('expenses'))->pluck('product_name')->all();
        $this->assertContains('昨天的支出', $namesYesterday);
        $this->assertNotContains('今天的支出', $namesYesterday);

        $csvYesterday = $this->csvFrom($component->instance()->exportExpenseCsv());
        $this->assertStringContainsString('昨天的支出', $csvYesterday);
        $this->assertStringNotContainsString('今天的支出', $csvYesterday);
    }

    /** 6b) 超过 50 条时显示「共 N 条 · 显示最近 50 条」，页面最多渲染最近 50 条（最老一条不出现）。 */
    public function test_支出超过50条时只渲染最近50条并提示显示最近50条(): void
    {
        PurchaseRecord::create([
            'record_date' => now()->subDays(30)->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '最老支出行', 'qty' => 1, 'unit' => '月',
            'unit_price' => 0, 'total' => '1.00',
        ]);
        foreach (range(1, 50) as $i) {
            PurchaseRecord::create([
                'record_date' => now()->subDays(10)->toDateString(),
                'category' => PurchaseRecord::CATEGORY_RENT,
                'product_name' => '近期支出' . $i, 'qty' => 1, 'unit' => '月',
                'unit_price' => 0, 'total' => '1.00',
            ]);
        }

        $component = Livewire::test(Ledger::class)
            ->assertSee('共 51 条')
            ->assertSee('显示最近 50 条')
            ->assertDontSee('最老支出行');

        $this->assertCount(50, $component->viewData('expenses'));
        $this->assertSame(51, (int) $component->viewData('expensesTotal'));
    }

    /** 7) 视图含新复选框文案与提示，且不再含旧文案「仅原材料有效」。 */
    public function test_视图含新复选框文案且不再含旧文案(): void
    {
        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->assertSee('入库（用本项目记支出时自动加库存）')
            ->assertSee('原材料化学品固定入库，其他类别勾选后生效。')
            ->assertSee('勾了入库的项目会自动入库')
            ->assertDontSee('仅原材料有效');
    }
}
