<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v1.5.0 T03：记账页三区块外壳回归（记一笔支出 → 进/出/存表格 → 经营概览）。
 *
 * 替代原 LedgerTabsTest（只验证页内标签外壳）：断言首屏支出、7 个快捷按钮、
 * R2 录入字段、化学品单价、R4 进/出/存表格与每行领料弹层、
 * R3 记账页不再渲染收入与应收两块。财务口径与业务断言仍由 LedgerTest 等用例覆盖。
 */
class LedgerLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_首屏最上方是记一笔支出且七个快捷按钮齐全(): void
    {
        $html = Livewire::test(Ledger::class)
            ->assertSee('记一笔支出')
            ->assertSee('房租')
            ->assertSee('水电')
            ->assertSee('桶')
            ->assertSee('打印机')
            ->assertSee('日常耗材')
            ->assertSee('化学品采购')
            ->assertSee('其他')
            ->assertSeeHtmlInOrder([
                'id="section-expense"',
                'id="section-stock"',
            ])
            ->assertDontSeeHtml('id="section-income"')
            ->assertDontSeeHtml('id="section-consumption"')
            ->assertDontSeeHtml('id="section-inventory"')
            ->assertDontSeeHtml('role="tablist"')
            ->assertDontSeeHtml("setActiveTab('expense')")
            ->html();

        $this->assertLessThan(
            strpos($html, 'id="section-stock"'),
            strpos($html, 'id="section-expense"'),
            '记一笔支出必须在进/出/存表格之前'
        );
    }

    /**
     * v1.5.0 R2 改写：普通项从「只填金额」变为「日期默认今天 + 数量默认 1 + 单位默认个 + 金额必填」，
     * 仍不暴露供应商 / 备注 / 单价输入；化学品才出现单价（见下方化学品用例）。
     */
    public function test_普通支出首屏显示日期数量单位金额且无单价供应商备注(): void
    {
        Livewire::test(Ledger::class)
            ->assertSet('selectedQuickItem', 'rent')
            ->assertSet('exp_product', '房租')
            ->assertSet('exp_qty', '1')
            ->assertSet('exp_unit', '月')
            ->assertSeeHtml('wire:submit.prevent="submitExpense"')
            ->assertSeeHtml('wire:model="exp_date"')
            ->assertSeeHtml('wire:model="exp_qty"')
            ->assertSeeHtml('wire:model="exp_unit"')
            ->assertSeeHtml('wire:model.live="exp_amount"')
            ->assertSeeHtml('wire:model.live="stockFrom"')
            ->assertSeeHtml('wire:model.live="stockTo"')
            ->assertDontSeeHtml('wire:click="openQuickItemManager"')
            ->assertSeeHtml('wire:click="openNewQuickItem"')
            ->assertDontSeeHtml('wire:model.live="exp_qty"') // 化学品数量才启用 live 反算
            ->assertDontSeeHtml('wire:model="exp_price"')
            ->assertDontSeeHtml('wire:model.live="exp_price"')
            ->assertDontSeeHtml('wire:model="exp_party"')
            ->assertDontSeeHtml('wire:model="exp_remark"')
            ->assertDontSeeHtml('wire:model="qiName"') // 管理抽屉默认关闭
            ->assertDontSee('对象 / 供应商');
    }

    public function test_七个快捷按钮点击后带出项目名与类别且其他需手填(): void
    {
        $component = Livewire::test(Ledger::class)
            ->assertSeeHtml("wire:click=\"selectQuickItem('rent')\"")
            ->assertSeeHtml("wire:click=\"selectQuickItem('utilities')\"")
            ->assertSeeHtml("wire:click=\"selectQuickItem('bucket')\"")
            ->assertSeeHtml("wire:click=\"selectQuickItem('printer')\"")
            ->assertSeeHtml("wire:click=\"selectQuickItem('supplies')\"")
            ->assertSeeHtml("wire:click=\"selectQuickItem('chemical')\"")
            ->assertSeeHtml("wire:click=\"selectQuickItem('other')\"");

        $component->call('selectQuickItem', 'printer')
            ->assertSet('exp_product', '打印机')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_SUPPLIES);

        $component->call('selectQuickItem', 'other')
            ->assertSet('exp_product', '')
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_OTHER);
    }

    public function test_化学品采购才展开数量单位单价并自动回填金额(): void
    {
        Livewire::test(Ledger::class)
            ->assertDontSeeHtml('wire:model.live="exp_qty"')
            ->call('selectQuickItem', 'chemical')
            ->assertSeeHtml('wire:model.live="exp_qty"')
            ->assertSeeHtml('wire:model="exp_unit"')
            ->assertSeeHtml('wire:model.live="exp_price"')
            ->assertSeeHtml('wire:model.live="exp_amount"')
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_price', '5')
            ->assertSet('exp_amount', '50.00')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', ['product_name' => '硫酸', 'total' => '50.00']);
        $this->assertDatabaseHas('inventories', ['product_name' => '硫酸', 'qty' => '10.00']);
    }

    public function test_进出存表格常驻显示品名余量单位且入库后即时刷新(): void
    {
        Livewire::test(Ledger::class)
            ->assertSee('进 / 出 / 存（库存）')
            ->assertSee('暂无库存与进出记录')
            ->assertSeeHtml('wire:model.live="stockFrom"')
            ->assertSeeHtml('wire:model.live="stockTo"')
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '5')
            ->call('submitExpense')
            ->assertSee('硫酸')
            ->assertSee('10.00')
            ->assertSee('kg')
            ->assertDontSee('暂无库存与进出记录');
    }

    public function test_领料折叠区已删除改为每行弹层且数量与备注可填(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸镍', 'qty' => 7, 'unit' => '包']);

        Livewire::test(Ledger::class)
            ->assertDontSeeHtml('id="section-consumption"')
            ->assertDontSeeHtml('wire:submit.prevent="addConsumption"')
            ->assertDontSeeHtml('wire:model="con_inventory_id"')
            ->assertDontSeeHtml('wire:model="con_qty"')
            ->assertDontSeeHtml('wire:model="con_remark"')
            ->assertSeeHtml('wire:click="openQuickConsumption(' . $inv->id . ')"')
            ->call('openQuickConsumption', $inv->id)
            ->assertSet('showQuickConsumeModal', true)
            ->assertSet('con_date', now()->format('Y-m-d'))
            ->assertSeeHtml('wire:submit.prevent="submitQuickConsumption"')
            ->assertSeeHtml('wire:model="quickConsumeQty"')
            ->assertSeeHtml('wire:model="quickConsumeRemark"')
            ->set('quickConsumeQty', '2')
            ->call('submitQuickConsumption')
            ->assertHasNoErrors()
            ->assertSet('showQuickConsumeModal', false);

        $this->assertEquals('5.00', Inventory::findOrFail($inv->id)->qty);
    }

    public function test_记账页不再渲染销售收入与应收两块且无手动收入入口(): void
    {
        SalesRecord::create(['record_date' => '2026-08-02', 'amount' => '1234.56']);
        PurchaseRecord::create([
            'record_date' => '2026-08-02',
            'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '末尾测试房租',
            'total' => '88.00',
        ]);

        Livewire::test(Ledger::class)
            ->assertDontSee('销售收入（只读）')
            ->assertDontSee('应收账款明细（未结款销售订单）')
            ->assertDontSeeHtml('id="section-income"')
            ->assertDontSeeHtml('wire:click="exportSalesCsv"')
            ->assertDontSee('1,234.56')
            ->assertDontSeeHtml('wire:click="addSale"')
            ->assertDontSeeHtml('wire:click="deleteSale"');

        // 数据仍可写、可在财报查看；只是不再出现在记账页 DOM。
        $this->assertEquals(1, SalesRecord::count());
        $this->assertDatabaseHas('purchase_records', ['product_name' => '末尾测试房租']);
    }

    public function test_进出存表格显示库存实时余量且无库存时显示空态(): void
    {
        $inv = Inventory::create(['product_name' => '硫酸镍', 'qty' => 7, 'unit' => '包']);

        Livewire::test(Ledger::class)
            ->assertSee('硫酸镍')
            ->assertSee('7.00')
            ->assertSee('包')
            ->assertDontSee('暂无库存与进出记录');

        $inv->delete();
        Livewire::test(Ledger::class)->assertSee('暂无库存与进出记录');
    }

    /**
     * v1.7.0 T03：支出合计卡仍是单卡（保留标题 + 月/季/年切换）；
     * 新建抽屉类别下拉只有 8 类白名单，旧 utilities/supplies 不从下拉露出。
     *
     * v5.8.0：支出明细头部新增类别筛选（按规格遍历 $categoryLabels，含历史兼容的 utilities/supplies），
     * 故「无旧类别」改为只断言新建抽屉的 qiCategory 下拉，不限制筛选下拉。
     */
    public function test_支出卡单卡切换控件与八类下拉且无旧类别(): void
    {
        $component = Livewire::test(Ledger::class)
            ->assertSee('支出合计')
            ->assertSeeHtml('wire:click="setExpensePeriod(\'month\')"')
            ->assertSeeHtml('wire:click="setExpensePeriod(\'quarter\')"')
            ->assertSeeHtml('wire:click="setExpensePeriod(\'year\')"')
            ->call('openNewQuickItem')
            ->assertSeeHtml('wire:model="qiCategory"')
            ->assertSeeHtml('value="raw_material"')
            ->assertSeeHtml('value="package"')
            ->assertSeeHtml('value="equipment"')
            ->assertSeeHtml('value="transport"')
            ->assertSeeHtml('value="entertainment"')
            ->assertSeeHtml('value="daily"')
            ->assertSeeHtml('value="rent"')
            ->assertSeeHtml('value="other"');

        $html = $component->html();
        $pos = strpos($html, 'wire:model="qiCategory"');
        $this->assertNotFalse($pos, '应存在新建抽屉的 qiCategory 下拉');
        $drawerSelect = substr($html, (int) $pos, 1200);
        $this->assertStringNotContainsString('value="utilities"', $drawerSelect);
        $this->assertStringNotContainsString('value="supplies"', $drawerSelect);
    }
}
