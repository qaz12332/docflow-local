<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Ledger;
use App\Models\ConsumptionRecord;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\QuickExpenseItem;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立验收（严过关）——v5.8.0 记账入库改造 + 支出明细筛选。
 *
 * 本文件为 QA 独立编写，不依赖工程师的 LedgerInventoryAllCategoriesTest，
 * 用独立的用例/断言交叉证明 H1–H4 四条需求线。
 */
class QaV58IndependentTest extends TestCase
{
    use RefreshDatabase;

    /** 走「＋新建项目」抽屉创建常用项目并返回 DB 行。 */
    private function makeItem(string $name, string $category, bool $inventory): QuickExpenseItem
    {
        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->set('qiName', $name)
            ->set('qiCategory', $category)
            ->set('qiInventory', $inventory)
            ->set('qiIsActive', true)
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        return QuickExpenseItem::where('name', $name)->firstOrFail();
    }

    /** 把 StreamedResponse 里的 CSV 内容取成字符串。 */
    private function csvFrom($response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /** 在当前默认 stock 区间（本月 1 号~今天）内取今天的日期。 */
    private function today(): string
    {
        return now()->toDateString();
    }

    // =====================================================================
    // H1 —— 入库全类别生效
    // =====================================================================

    /** H1-a：设备类（非原材料）勾入库 → 端到端入库、affects_inventory=1、消息含「库存已更新」、展示「·入库」。 */
    public function test_h1_设备类勾选入库_端到端入库并展示(): void
    {
        $item = $this->makeItem('切割机', PurchaseRecord::CATEGORY_EQUIPMENT, true);
        $this->assertTrue((bool) $item->inventory, '设备勾入库应保存 inventory=1');

        $component = Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_EQUIPMENT)
            ->assertSet('exp_inventory', true)
            ->set('exp_qty', '2')
            ->set('exp_unit', '台')
            ->set('exp_amount', '500')
            ->call('submitExpense')
            ->assertHasNoErrors()
            ->assertSee('库存已更新');

        $rec = PurchaseRecord::where('product_name', '切割机')->firstOrFail();
        $this->assertSame(PurchaseRecord::CATEGORY_EQUIPMENT, $rec->category);
        $this->assertSame(1, (int) $rec->affects_inventory, '非原材料入库记录应写 affects_inventory=1');
        $this->assertEquals(2, (float) $rec->qty);
        $this->assertSame('台', $rec->unit);
        $this->assertEquals(500, (float) $rec->total);

        $inv = Inventory::where('product_name', '切割机')->firstOrFail();
        $this->assertEquals(2, (float) $inv->qty);
        $this->assertSame('台', $inv->unit);

        // 常用项目按钮上显示「·入库」徽标
        $component->assertSee('·入库');
    }

    /** H1-b：不勾入库 → 保存 inventory=0、记支出不建库存、affects_inventory=0、消息不含「库存已更新」；删除也不回滚。 */
    public function test_h1_不勾入库_不加库存_删除也不回滚(): void
    {
        $item = $this->makeItem('日常杂项', PurchaseRecord::CATEGORY_DAILY, false);
        $this->assertFalse((bool) $item->inventory);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->assertSet('exp_inventory', false)
            ->set('exp_qty', '2')
            ->set('exp_amount', '30')
            ->call('submitExpense')
            ->assertHasNoErrors()
            ->assertDontSee('库存已更新');

        $rec = PurchaseRecord::where('product_name', '日常杂项')->firstOrFail();
        $this->assertSame(0, (int) $rec->affects_inventory);
        $this->assertSame(0, Inventory::count(), '不勾入库不应建任何库存行');

        // 删除该笔支出：不该凭空回滚/报错
        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);
        $this->assertSame(0, Inventory::count());
        $this->assertSame(0, PurchaseRecord::count());
    }

    /** H1-c：删除入库的非原材料支出 → 库存回滚归零且无引用时清掉空库存行。 */
    public function test_h1_删除入库的非原材料支出_回滚并清理空库存行(): void
    {
        $item = $this->makeItem('包装箱', PurchaseRecord::CATEGORY_PACKAGE, true);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '5')
            ->set('exp_unit', '箱')
            ->set('exp_amount', '50')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $rec = PurchaseRecord::where('product_name', '包装箱')->firstOrFail();
        $this->assertEquals(5, (float) Inventory::where('product_name', '包装箱')->value('qty'));

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $this->assertSame(0, PurchaseRecord::count());
        $this->assertSame(0, Inventory::where('product_name', '包装箱')->count(), '归零且无引用应清理空库存行');
    }

    /** H1-d：删除入库支出，但同品名还有别的记录引用时，库存行即使归零也保留。 */
    public function test_h1_删除入库支出_仍有其他引用时保留库存行(): void
    {
        $item = $this->makeItem('包装桶', PurchaseRecord::CATEGORY_PACKAGE, true);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '5')
            ->set('exp_amount', '50')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $rec = PurchaseRecord::where('product_name', '包装桶')->firstOrFail();

        // 另一条同品名的领料记录 → 属于「仍有引用」
        ConsumptionRecord::create([
            'record_date' => $this->today(),
            'product_name' => '包装桶',
            'qty' => 1,
            'unit' => '个',
        ]);

        Livewire::test(Ledger::class)->call('deleteExpense', $rec->id);

        $inv = Inventory::where('product_name', '包装桶')->first();
        $this->assertNotNull($inv, '仍有记录引用时不得删除库存行');
        $this->assertEquals(0, (float) $inv->qty);
    }

    /** H1-e：原材料化学品强制入库——即使传入 qiInventory=false 也保存 inventory=1。 */
    public function test_h1_原材料强制入库_勾选false仍存1(): void
    {
        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->set('qiName', '硫酸甲')
            ->set('qiCategory', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('qiInventory', false) // 故意传 false
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        $row = QuickExpenseItem::where('name', '硫酸甲')->firstOrFail();
        $this->assertTrue((bool) $row->inventory, '原材料化学品固定入库，不受勾选值影响');
    }

    /** H1-f：原材料直接 set(exp_category) 后 addExpense（不走 selectQuickItem）也入库、消息为原材料采购。 */
    public function test_h1_原材料直接addExpense不经selectQuickItem仍入库(): void
    {
        Livewire::test(Ledger::class)
            ->set('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('exp_product', '烧碱')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '2')
            ->call('addExpense')
            ->assertHasNoErrors()
            ->assertSee('已登记原材料采购（库存已更新）');

        $rec = PurchaseRecord::where('product_name', '烧碱')->firstOrFail();
        $this->assertSame(1, (int) $rec->affects_inventory);
        $this->assertEquals(20, (float) $rec->total, '原材料 total 仍为 数量×单价');

        $inv = Inventory::where('product_name', '烧碱')->firstOrFail();
        $this->assertEquals(10, (float) $inv->qty);
    }

    /** H1-g：非原材料勾入库但数量为 0 → 不入库、不建空库存行、affects_inventory=0。 */
    public function test_h1_勾入库但数量为0_不入库不建空行(): void
    {
        $item = $this->makeItem('耗材零', PurchaseRecord::CATEGORY_DAILY, true);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '0')
            ->set('exp_amount', '100')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $rec = PurchaseRecord::where('product_name', '耗材零')->firstOrFail();
        $this->assertSame(0, (int) $rec->affects_inventory, '数量为 0 不应标记入库');
        $this->assertSame(0, Inventory::count(), '数量为 0 不应创建空库存行');
        $this->assertEquals(100, (float) $rec->total, '金额仍按用户填的 100 记');
    }

    /** H1-h：负数数量、负数金额仍被校验拒绝，且不写入任何记录。 */
    public function test_h1_负数数量与负金额被拒绝(): void
    {
        $item = $this->makeItem('耗材负', PurchaseRecord::CATEGORY_DAILY, true);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '-2')
            ->set('exp_amount', '100')
            ->call('submitExpense')
            ->assertHasErrors('exp_qty');

        $this->assertSame(0, PurchaseRecord::where('product_name', '耗材负')->count());

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '2')
            ->set('exp_amount', '-50')
            ->call('submitExpense')
            ->assertHasErrors('exp_amount');

        $this->assertSame(0, PurchaseRecord::where('product_name', '耗材负')->count());
        $this->assertSame(0, Inventory::count());
    }

    /** H1-i：stockRows() 含非原材料入库行（in_qty/remaining 正确），stockDetailRows() 展开可见该进货；不勾入库的排除。 */
    public function test_h1_进出存与进货明细包含非原材料入库行(): void
    {
        // 入库的设备
        $in = $this->makeItem('入库设备', PurchaseRecord::CATEGORY_EQUIPMENT, true);
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $in->item_key)
            ->set('exp_qty', '3')
            ->set('exp_unit', '台')
            ->set('exp_amount', '90')
            ->call('submitExpense')
            ->assertHasNoErrors();

        // 不入库的日常项目（同品名不同名，避免混淆）
        $out = $this->makeItem('不入库日常', PurchaseRecord::CATEGORY_DAILY, false);
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $out->item_key)
            ->set('exp_qty', '4')
            ->set('exp_amount', '40')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $component = Livewire::test(Ledger::class);

        $rows = collect($component->instance()->stockRows());
        $row = $rows->firstWhere('key', '入库设备');
        $this->assertNotNull($row, 'stockRows 应包含非原材料入库行');
        $this->assertEquals(3, (float) $row['in_qty']);
        $this->assertEquals(3, (float) $row['remaining']);
        $this->assertSame('台', $row['unit']);

        $this->assertNull($rows->firstWhere('key', '不入库日常'), '未勾入库的支出不应出现在进出存');

        $component->call('toggleStockDetail', '入库设备');
        $detail = $component->instance()->stockDetailRows();
        $this->assertCount(1, $detail['purchase']);
        $this->assertEquals(3, (float) $detail['purchase'][0]['qty']);
    }

    /** H1-j：首页库存速览（Dashboard analytics.inventory）把新入库的非原材料品名纳入。 */
    public function test_h1_首页库存速览纳入新入库的非原材料品名(): void
    {
        $item = $this->makeItem('速览设备', PurchaseRecord::CATEGORY_EQUIPMENT, true);
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_qty', '1')
            ->set('exp_amount', '10')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $analytics = Livewire::test(Dashboard::class)->get('analytics');
        $names = collect($analytics['inventory'])->pluck('name')->all();
        $this->assertContains('速览设备', $names, '首页库存速览应包含非原材料入库的品名');
    }

    /** H1-k：迁移回填历史 raw_material 记录为 affects_inventory=1，且可反复执行（幂等）。 */
    public function test_h1_迁移回填历史原材料记录为入库且幂等(): void
    {
        $rec = PurchaseRecord::create([
            'record_date' => $this->today(),
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '历史原料A',
            'qty' => 4,
            'unit' => 'kg',
            'unit_price' => 5,
            'total' => 20,
            'affects_inventory' => false, // 模拟迁移前的历史行
        ]);
        $this->assertSame(0, (int) $rec->fresh()->affects_inventory);

        /** @var \Illuminate\Database\Migrations\Migration $migration */
        $migration = require database_path('migrations/2026_12_20_000001_add_affects_inventory_to_purchase_records.php');
        $migration->up();
        $this->assertSame(1, (int) $rec->fresh()->affects_inventory, '历史原材料应被回填为入库');

        // 幂等：再执行一次不报错且结果一致
        $migration->up();
        $this->assertSame(1, (int) $rec->fresh()->affects_inventory);

        // 且能被 scope 查到
        $this->assertTrue(PurchaseRecord::query()->inventoryAffecting()->whereKey($rec->id)->exists());
    }

    // =====================================================================
    // H2 —— 支出明细筛选与 50 条上限
    // =====================================================================

    /** 造跨类别、跨日期的基础数据。 */
    private function seedMixedExpenses(): void
    {
        $today = $this->today();
        $yesterday = now()->subDay()->toDateString();

        $customer = Customer::create(['name' => '筛选客户']);
        SalesRecord::create(['record_date' => $today, 'customer_id' => $customer->id, 'amount' => '999.00', 'remark' => '销售收入']);
        ConsumptionRecord::create(['record_date' => $today, 'product_name' => '领料品', 'qty' => 1, 'unit' => 'kg', 'remark' => '领料']);

        PurchaseRecord::create(['record_date' => $today, 'category' => 'package', 'product_name' => '包装A', 'qty' => 1, 'unit' => '个', 'unit_price' => 0, 'total' => '100.00']);
        PurchaseRecord::create(['record_date' => $today, 'category' => 'rent', 'product_name' => '房租房东', 'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => '200.00']);
        PurchaseRecord::create(['record_date' => $yesterday, 'category' => 'equipment', 'product_name' => '设备B', 'qty' => 1, 'unit' => '台', 'unit_price' => 0, 'total' => '300.00']);
    }

    /** H2-a：filterCategory 只影响支出明细列表，不影响收入/消耗/支出分类合计卡。 */
    public function test_h2_类别筛选只影响支出明细不影响其他口径(): void
    {
        $this->seedMixedExpenses();

        $c = Livewire::test(Ledger::class)->set('filterCategory', 'package');

        $names = collect($c->viewData('expenses'))->pluck('product_name')->all();
        $this->assertSame(['包装A'], $names, 'filterCategory=package 只应看到该类别');

        // 销售收入与消耗不受类别筛选影响
        $this->assertCount(1, $c->viewData('sales'), '收入明细不受支出类别筛选影响');
        $this->assertCount(1, $c->viewData('consumptions'), '消耗明细不受支出类别筛选影响');

        // 支出合计卡（独立查询）仍按全类别汇总 = 100 + 200 + 300 = 600
        $breakdown = $c->instance()->categoryBreakdown();
        $this->assertEquals(600, (float) $breakdown['total'], '支出分类合计卡不应被类别筛选改动');
    }

    /** H2-b：日期 + 类别组合筛选生效；清除后恢复全量。 */
    public function test_h2_日期与类别组合筛选及清除(): void
    {
        $this->seedMixedExpenses();

        $c = Livewire::test(Ledger::class);
        $this->assertCount(3, $c->viewData('expenses'));

        // 只按起始日期：今天起（不含昨天的设备B）
        $c->set('filterFrom', $this->today());
        $names = collect($c->viewData('expenses'))->pluck('product_name')->all();
        sort($names);
        $this->assertSame(['包装A', '房租房东'], $names);

        // 起始日期 + 类别：今天起 + package
        $c->set('filterCategory', 'package');
        $this->assertSame(['包装A'], collect($c->viewData('expenses'))->pluck('product_name')->all());

        // 清除全部筛选 → 恢复 3 条
        $c->set('filterFrom', '')->set('filterTo', '')->set('filterCategory', '');
        $this->assertCount(3, $c->viewData('expenses'));
    }

    /**
     * filterTo 端点日修复验证（对应 QA 报告观察项 #1，工程师已修 applyDateRange 上界补 23:59:59）。
     *
     * 口径：record_date 按 date cast 以「Y-m-d 00:00:00」落库，故上界必须补到 23:59:59，
     * 「至某天」才包含该天；下界 filterFrom 仍按 00:00:00 包含当天，行为未变。
     */
    public function test_filterTo端点日包含当天记录_修复验证(): void
    {
        $today = $this->today();
        $yesterday = now()->subDay()->toDateString();

        PurchaseRecord::create([
            'record_date' => $today, 'category' => 'package', 'product_name' => '今天品',
            'qty' => 1, 'unit' => '个', 'unit_price' => 0, 'total' => '1.00', 'affects_inventory' => false,
        ]);
        PurchaseRecord::create([
            'record_date' => $yesterday, 'category' => 'package', 'product_name' => '昨天品',
            'qty' => 1, 'unit' => '个', 'unit_price' => 0, 'total' => '1.00', 'affects_inventory' => false,
        ]);

        // filterTo=今天：今天与昨天都在（上界补 23:59:59，不漏当天）
        $c = Livewire::test(Ledger::class)->set('filterTo', $today);
        $names = collect($c->viewData('expenses'))->pluck('product_name')->all();
        $this->assertCount(2, $names);
        $this->assertContains('今天品', $names, 'filterTo=今天 必须包含今天的记录');

        // filterTo=昨天：只含昨天，今天的记录被排除
        $c->set('filterTo', $yesterday);
        $this->assertSame(['昨天品'], collect($c->viewData('expenses'))->pluck('product_name')->all());

        // CSV 导出同口径：filterTo=昨天 含昨天、不含今天
        $csv = $this->csvFrom($c->instance()->exportExpenseCsv());
        $this->assertStringContainsString('昨天品', $csv);
        $this->assertStringNotContainsString('今天品', $csv);

        // filterFrom + filterTo 同为今天 → 只含今天
        $c->set('filterFrom', $today)->set('filterTo', $today);
        $this->assertSame(['今天品'], collect($c->viewData('expenses'))->pluck('product_name')->all());
    }

    /** filterTo / filterFrom 跨月、跨年边界：上界含端点日、下界含端点日，都不越界串月。 */
    public function test_日期筛选跨月跨年边界正确(): void
    {
        $rows = [
            ['2026-11-30', '十一月末'],
            ['2026-12-01', '十二月初'],
            ['2026-12-31', '十二月末'],
            ['2027-01-01', '一月初始'],
        ];
        foreach ($rows as [$date, $name]) {
            PurchaseRecord::create([
                'record_date' => $date, 'category' => 'package', 'product_name' => $name,
                'qty' => 1, 'unit' => '个', 'unit_price' => 0, 'total' => '1.00', 'affects_inventory' => false,
            ]);
        }

        // filterTo=2026-11-30 含端点的十一月末，不含十二月初
        $c = Livewire::test(Ledger::class)->set('filterTo', '2026-11-30');
        $this->assertSame(['十一月末'], collect($c->viewData('expenses'))->pluck('product_name')->all());

        // filterTo=2026-12-31 含十二月末，不含 2027-01-01
        $c->set('filterTo', '2026-12-31');
        $names = collect($c->viewData('expenses'))->pluck('product_name')->all();
        sort($names);
        $this->assertSame(['十一月末', '十二月初', '十二月末'], $names);

        // filterFrom=2027-01-01 只含一月初始
        $c = Livewire::test(Ledger::class)->set('filterFrom', '2027-01-01');
        $this->assertSame(['一月初始'], collect($c->viewData('expenses'))->pluck('product_name')->all());

        // 区间 2026-12-01 ~ 2026-12-31 恰含十二月初/十二月末
        $c->set('filterFrom', '2026-12-01')->set('filterTo', '2026-12-31');
        $names = collect($c->viewData('expenses'))->pluck('product_name')->all();
        sort($names);
        $this->assertSame(['十二月初', '十二月末'], $names);
    }

    /** H2-c：非法/未知类别值不参与过滤（回落全部），不报错。 */
    public function test_h2_非法类别值不过滤(): void
    {
        $this->seedMixedExpenses();
        $c = Livewire::test(Ledger::class)->set('filterCategory', 'not_a_real_category');
        $this->assertCount(3, $c->viewData('expenses'));
    }

    /** H2-d：>50 条时只渲染最近 50 条、最老一条不出现、出现「共 51 条」与「显示最近 50 条」，库里仍 51 条。 */
    public function test_h2_超50条只显示最近50条并提示总数(): void
    {
        $base = now()->subDays(60);
        for ($i = 1; $i <= 51; $i++) {
            PurchaseRecord::create([
                'record_date' => $base->copy()->addDays($i)->toDateString(),
                'category' => 'daily',
                'product_name' => '批量' . $i,
                'qty' => 1,
                'unit' => '个',
                'unit_price' => 0,
                'total' => number_format($i, 2, '.', ''),
                'affects_inventory' => false,
            ]);
        }

        $c = Livewire::test(Ledger::class);
        $expenses = $c->viewData('expenses');

        $this->assertCount(50, $expenses, '明细最多渲染 50 条');
        $shown = collect($expenses)->pluck('product_name')->all();
        $this->assertNotContains('批量1', $shown, '最老的一条（批量1）不应出现');
        $this->assertContains('批量51', $shown, '最新一条应出现');

        $c->assertSee('共 51 条');
        $c->assertSee('显示最近 50 条');
        $this->assertSame(51, PurchaseRecord::count(), '库里仍应是 51 条，只是显示受限');
    }

    /** H2-e：筛选后按筛选口径计数；筛选后 <=50 时不应误报「显示最近 50 条」。 */
    public function test_h2_筛选后总数按筛选口径且不误报提示(): void
    {
        $base = now()->subDays(60);
        // 51 条 daily + 3 条 package
        for ($i = 1; $i <= 51; $i++) {
            PurchaseRecord::create([
                'record_date' => $base->copy()->addDays($i)->toDateString(),
                'category' => 'daily', 'product_name' => '日常' . $i,
                'qty' => 1, 'unit' => '个', 'unit_price' => 0,
                'total' => '1.00', 'affects_inventory' => false,
            ]);
        }
        for ($i = 1; $i <= 3; $i++) {
            PurchaseRecord::create([
                'record_date' => $this->today(),
                'category' => 'package', 'product_name' => '包装' . $i,
                'qty' => 1, 'unit' => '个', 'unit_price' => 0,
                'total' => '1.00', 'affects_inventory' => false,
            ]);
        }

        $c = Livewire::test(Ledger::class)->set('filterCategory', 'package');
        $this->assertCount(3, $c->viewData('expenses'));
        $c->assertSee('共 3 条');
        $c->assertDontSee('显示最近 50 条');
    }

    /** H2-f：页面只有一组日期筛选（wire:model.live="filterFrom" 唯一）；新筛选下拉含历史类别；抽屉下拉仍无旧 code。 */
    public function test_h2_页面只有一组日期筛选且下拉白名单正确(): void
    {
        // 打开新建项目抽屉，才能断言抽屉里的 qiCategory 下拉
        $html = Livewire::test(Ledger::class)->call('openNewQuickItem')->html();

        // 只出现一组日期起止筛选（旧底部块已删）
        $this->assertSame(1, substr_count($html, 'wire:model.live="filterFrom"'), 'filterFrom 应只出现一组');
        $this->assertSame(1, substr_count($html, 'wire:model.live="filterTo"'), 'filterTo 应只出现一组');
        $this->assertSame(1, substr_count($html, 'wire:model.live="filterCategory"'), '类别筛选应只有一组');

        // 类别筛选下拉：含全部历史兼容类别（用于筛旧记录）
        $this->assertMatchesRegularExpression(
            '/<select[^>]*wire:model\.live="filterCategory"[^>]*>(.*?)<\/select>/s',
            $html
        );
        preg_match('/<select[^>]*wire:model\.live="filterCategory"[^>]*>(.*?)<\/select>/s', $html, $m);
        $filterSelect = $m[1];
        $this->assertStringContainsString('value="utilities"', $filterSelect);
        $this->assertStringContainsString('value="supplies"', $filterSelect);
        $this->assertStringContainsString('value="package"', $filterSelect);
        $this->assertStringContainsString('全部类别', $filterSelect);

        // 新建项目抽屉的 qiCategory 下拉：仍严格 8 类白名单，不含旧 code（铁律不得弱化）
        $this->assertStringContainsString('wire:model="qiCategory"', $html);
        preg_match('/<select[^>]*wire:model="qiCategory"[^>]*>(.*?)<\/select>/s', $html, $m2);
        $this->assertNotEmpty($m2, '应能定位到新建抽屉的 qiCategory 下拉');
        $drawerSelect = $m2[1];
        $this->assertSame(8, substr_count($drawerSelect, '<option'), '抽屉类别下拉应恰好 8 个选项');
        $this->assertStringNotContainsString('value="utilities"', $drawerSelect);
        $this->assertStringNotContainsString('value="supplies"', $drawerSelect);
    }

    /** H2-g：CSV 导出同步类别筛选，且仍受日期范围约束；清空后导出全部。 */
    public function test_h2_CSV导出同步类别与日期筛选(): void
    {
        $this->seedMixedExpenses();

        $c = Livewire::test(Ledger::class)->set('filterCategory', 'package');
        $csv = $this->csvFrom($c->instance()->exportExpenseCsv());
        $this->assertStringContainsString('包装A', $csv);
        $this->assertStringNotContainsString('房租房东', $csv);
        $this->assertStringNotContainsString('设备B', $csv);

        // 清空类别 → 全部三条都在
        $c->set('filterCategory', '');
        $csvAll = $this->csvFrom($c->instance()->exportExpenseCsv());
        $this->assertStringContainsString('包装A', $csvAll);
        $this->assertStringContainsString('房租房东', $csvAll);
        $this->assertStringContainsString('设备B', $csvAll);

        // 日期范围仍生效：只导今天起 → 不含昨天的设备B
        $c->set('filterFrom', $this->today());
        $csvToday = $this->csvFrom($c->instance()->exportExpenseCsv());
        $this->assertStringContainsString('包装A', $csvToday);
        $this->assertStringNotContainsString('设备B', $csvToday);
    }

    // =====================================================================
    // H3 —— 版本 / 白名单 / 口径审查
    // =====================================================================

    /** H3-a：版本 5.12.0 / 2026-12-21、CHANGELOG 含 v5.8.0 记录、无旧文案残留。 */
    public function test_h3_版本号与变更记录及旧文案清理(): void
    {
        $this->assertSame('5.12.0', (string) config('version.app'));
        $this->assertSame('2026-12-21', (string) config('version.released_at'));

        $changelog = (string) file_get_contents(base_path('VERSION-CHANGELOG.md'));
        $this->assertStringContainsString('- v5.8.0 (2026-12-20)', $changelog);

        $blade = (string) file_get_contents(resource_path('views/livewire/ledger/index.blade.php'));
        // 旧文案「仅原材料有效」「化学品采购会自动入库」「进 / 出 / 存（化学品）」应已清理
        $this->assertStringNotContainsString('仅原材料有效', $blade);
        $this->assertStringNotContainsString('化学品采购会自动入库', $blade);
        $this->assertStringNotContainsString('进 / 出 / 存（化学品）', $blade);
        $this->assertStringContainsString('勾了入库的项目会自动入库', $blade);
    }

    /** H3-b：8 类白名单铁律——creatableCategories 恰 8 项不含旧 code；旧 code 保存被拒。 */
    public function test_h3_八类白名单铁律与旧code保存被拒(): void
    {
        $this->assertCount(8, PurchaseRecord::$creatableCategories);
        $this->assertArrayNotHasKey('utilities', PurchaseRecord::$creatableCategories);
        $this->assertArrayNotHasKey('supplies', PurchaseRecord::$creatableCategories);
        // 展示兼容表仍有 10 项（含旧 code 供历史记录显示）
        $this->assertArrayHasKey('utilities', PurchaseRecord::$categoryLabels);
        $this->assertArrayHasKey('supplies', PurchaseRecord::$categoryLabels);

        foreach (['utilities', 'supplies'] as $oldCode) {
            Livewire::test(Ledger::class)
                ->call('openNewQuickItem')
                ->set('qiName', '旧类测试')
                ->set('qiCategory', $oldCode)
                ->call('saveQuickItem')
                ->assertHasErrors('qiCategory');
        }

        $this->assertSame(0, QuickExpenseItem::where('name', '旧类测试')->count(), '旧 code 不得保存进常用项目');
    }

    /** H3-c：采购订单结款入账（postToLedger）写 affects_inventory=true，撤销（reverseFromLedger）配套回滚、不留孤儿。 */
    public function test_h3_采购订单入账写affects_inventory并撤销平衡(): void
    {
        $supplier = Customer::create(['name' => '供应甲']);
        $order = Order::create([
            'order_no' => 'CG-QA-5801',
            'customer_id' => $supplier->id,
            'type' => Order::TYPE_PURCHASE,
            'status' => Order::STATUS_SETTLED,
            'order_date' => $this->today(),
            'settle_date' => $this->today(),
            'total_amount' => '50.00',
        ]);
        $order->items()->create([
            'product_name' => '原料M', 'qty' => 5, 'unit' => 'kg', 'unit_price' => '10', 'subtotal' => '50',
        ]);

        $order->postToLedger();
        $rec = PurchaseRecord::where('product_name', '原料M')->firstOrFail();
        $this->assertSame(1, (int) $rec->affects_inventory, '采购订单入账应显式写 affects_inventory=1');

        $inv = Inventory::where('product_name', '原料M')->firstOrFail();
        $this->assertEquals(5, (float) $inv->qty);

        // 撤销：采购记录删除、库存回减
        $order->reverseFromLedger();
        $this->assertSame(0, PurchaseRecord::where('product_name', '原料M')->count());
        $this->assertEquals(0, (float) Inventory::where('product_name', '原料M')->value('qty'));
    }

    /** H3-d：v5.12.0 inventoryAffecting() scope 只认 affects_inventory=true，且与日期条件正确分组不泄漏。 */
    public function test_h3_进货scope口径且与日期条件正确分组(): void
    {
        $today = $this->today();
        $outside = now()->subYear()->toDateString();

        // 原材料勾入库 → 命中
        PurchaseRecord::create(['record_date' => $today, 'category' => 'raw_material', 'product_name' => '原料甲', 'qty' => 1, 'unit' => 'kg', 'unit_price' => 1, 'total' => 1, 'affects_inventory' => true]);
        // 非原材料勾入库
        PurchaseRecord::create(['record_date' => $today, 'category' => 'package', 'product_name' => '包装乙', 'qty' => 1, 'unit' => '个', 'unit_price' => 0, 'total' => 1, 'affects_inventory' => true]);
        // 非原材料未勾入库 → 排除
        PurchaseRecord::create(['record_date' => $today, 'category' => 'rent', 'product_name' => '房租丙', 'qty' => 1, 'unit' => '月', 'unit_price' => 0, 'total' => 1, 'affects_inventory' => false]);
        // 区间外的原材料 → 不该被日期条件之外的 orWhere 泄漏出来
        PurchaseRecord::create(['record_date' => $outside, 'category' => 'raw_material', 'product_name' => '上年原料', 'qty' => 1, 'unit' => 'kg', 'unit_price' => 1, 'total' => 1, 'affects_inventory' => true]);
        // 原材料但取消入库 → 也不该命中（v5.12.0：flag 是唯一依据）
        PurchaseRecord::create(['record_date' => $today, 'category' => 'raw_material', 'product_name' => '原料丁未入库', 'qty' => 1, 'unit' => 'kg', 'unit_price' => 1, 'total' => 1, 'affects_inventory' => false]);

        $names = PurchaseRecord::query()
            ->inventoryAffecting()
            ->whereBetween('record_date', [$today . ' 00:00:00', $today . ' 23:59:59'])
            ->pluck('product_name')
            ->all();

        $this->assertContains('原料甲', $names);
        $this->assertContains('包装乙', $names);

        $this->assertNotContains('房租丙', $names);
        $this->assertNotContains('原料丁未入库', $names, '原材料取消入库后不应被 scope 查出');
        $this->assertNotContains('上年原料', $names, '日期条件必须对 orWhere 分支同样生效（括号分组）');
    }

    // =====================================================================
    // H4 —— 回归
    // =====================================================================

    /** H4-a：原材料金额口径：默认 数量×单价；手动改金额后反算单价，total 等于用户所见。 */
    public function test_h4_原材料金额口径与手动改金额反算单价(): void
    {
        Livewire::test(Ledger::class)
            ->set('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('exp_product', '丙酮')
            ->set('exp_qty', '2')
            ->set('exp_price', '5')
            ->assertSet('exp_amount', '10.00')
            ->call('addExpense')
            ->assertHasNoErrors();

        $first = PurchaseRecord::where('product_name', '丙酮')->firstOrFail();
        $this->assertEquals(10, (float) $first->total);

        // 手动改金额 100（qty 2）→ 反算单价 50，total 100
        Livewire::test(Ledger::class)
            ->set('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->set('exp_product', '丙酮二')
            ->set('exp_qty', '2')
            ->set('exp_amount', '100') // 手动覆盖
            ->call('submitExpense')
            ->assertHasNoErrors();

        $second = PurchaseRecord::where('product_name', '丙酮二')->firstOrFail();
        $this->assertEquals(100, (float) $second->total);
        $this->assertEquals(50, (float) $second->unit_price);
        $this->assertSame(1, (int) $second->affects_inventory);
    }

    /** H4-b：日常项目可记 0 元（v5.2.0 口径保持），且不影响库存。 */
    public function test_h4_日常项目可记0元(): void
    {
        $item = $this->makeItem('房租零元', PurchaseRecord::CATEGORY_RENT, false);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', $item->item_key)
            ->set('exp_amount', '0')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $rec = PurchaseRecord::where('product_name', '房租零元')->firstOrFail();
        $this->assertEquals(0, (float) $rec->total);
        $this->assertSame(0, Inventory::count());
    }

    /** H4-c：常用项目新增 / 编辑 / 停用 / 删除仍正常。 */
    public function test_h4_常用项目增改停用删除(): void
    {
        $item = $this->makeItem('车费', PurchaseRecord::CATEGORY_TRANSPORT, false);
        $this->assertSame('item_' . $item->id, $item->item_key);

        Livewire::test(Ledger::class)
            ->call('editQuickItem', $item->id)
            ->set('qiName', '车费改')
            ->set('qiIsActive', false)
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        $row = QuickExpenseItem::findOrFail($item->id);
        $this->assertSame('车费改', $row->name);
        $this->assertFalse((bool) $row->is_active);
        $this->assertSame('item_' . $item->id, $row->item_key, 'item_key 编辑后应保持稳定');

        Livewire::test(Ledger::class)->call('deleteQuickItem', $item->id);
        $this->assertSame(0, QuickExpenseItem::where('id', $item->id)->count());
    }

    /** H4-d：领料超库存被拒；三份 CSV 导出仍可用。 */
    public function test_h4_领料超库存被拒且三份CSV可导出(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸原料', 'qty' => 5, 'unit' => 'kg']);

        Livewire::test(Ledger::class)
            ->set('con_date', $this->today())
            ->set('con_inventory_id', $inv->id)
            ->set('con_qty', '6')
            ->call('addConsumption')
            ->assertHasErrors('con_qty');

        $this->assertSame(0, ConsumptionRecord::count());
        $this->assertEquals(5, (float) $inv->fresh()->qty);

        // 正常领料 2 → 库存 3
        Livewire::test(Ledger::class)
            ->set('con_date', $this->today())
            ->set('con_inventory_id', $inv->id)
            ->set('con_qty', '2')
            ->call('addConsumption')
            ->assertHasNoErrors();
        $this->assertEquals(3, (float) $inv->fresh()->qty);

        // 三份 CSV 都能出内容
        $this->seedMixedExpenses();
        $c = Livewire::test(Ledger::class);
        $this->assertStringContainsString('日期', $this->csvFrom($c->instance()->exportSalesCsv()));
        $this->assertStringContainsString('日期', $this->csvFrom($c->instance()->exportExpenseCsv()));
        $this->assertStringContainsString('日期', $this->csvFrom($c->instance()->exportConsumptionCsv()));
        $this->assertStringContainsString('领料品', $this->csvFrom($c->instance()->exportConsumptionCsv()));
    }
}
