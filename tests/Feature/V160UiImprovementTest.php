<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\PurchaseRecord;
use App\Models\QuickExpenseItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v1.6.0 界面优化回归：快捷按钮分组 / 新建入口 / 单位建议 / 移除毛利卡 / 首页记账入口。
 *
 * 本用例只验证展示层与表单组装层；库存增减、超库存拦截、删除回滚、
 * 财务报表收入利润口径均由既有用例覆盖，本轮一律不改。
 */
class V160UiImprovementTest extends TestCase
{
    use RefreshDatabase;

    public function test_快捷按钮按化学品与日常项目两组展示(): void
    {
        $html = Livewire::test(Ledger::class)
            ->assertSee('化学品')
            ->assertSee('日常项目')
            ->assertSee('化学品采购')
            ->assertSee('房租')
            ->html();

        $this->assertLessThan(
            strpos($html, '>化学品采购<'),
            strpos($html, '>化学品<'),
            '「化学品」组标题必须在化学品采购按钮之前'
        );
        $this->assertLessThan(
            strpos($html, '>房租<'),
            strpos($html, '>日常项目<'),
            '「日常项目」组标题必须在房租按钮之前'
        );
    }

    public function test_醒目新建按钮打开抽屉且强制为新增态(): void
    {
        $row = QuickExpenseItem::where('item_key', 'rent')->firstOrFail();

        Livewire::test(Ledger::class)
            ->assertSeeHtml('wire:click="openNewQuickItem"')
            ->assertSee('＋')
            ->call('editQuickItem', $row->id)
            ->assertSet('qiEditingId', $row->id)
            ->call('openNewQuickItem')
            ->assertSet('showQuickItemManager', true)
            ->assertSet('qiEditingId', null)
            ->assertSet('qiName', '')
            ->assertSee('新增项目');
    }

    public function test_单位下拉可手填且按项目给出建议值(): void
    {
        Livewire::test(Ledger::class)
            ->assertSet('exp_unit', '月')
            ->assertSeeHtml('list="ledger-unit-suggestions"')
            ->assertSeeHtml('wire:model="exp_unit"')
            ->assertSeeHtml('<datalist id="ledger-unit-suggestions">')
            ->assertSeeHtml('value="月"')
            ->assertSeeHtml('value="公斤"')
            ->call('selectQuickItem', 'chemical')
            ->assertSet('exp_unit', '公斤')
            ->call('selectQuickItem', 'printer')
            ->assertSet('exp_unit', '个')
            ->call('selectQuickItem', 'other')
            ->assertSet('exp_unit', '个')
            ->set('exp_unit', '桶') // 用户手动覆盖建议值
            ->assertSet('exp_unit', '桶');
    }

    public function test_化学品单位手填值仍落库且普通项数量单位现在也可落库(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', '硫酸镍')
            ->set('exp_qty', '3')
            ->set('exp_unit', '桶')
            ->set('exp_price', '20')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '硫酸镍',
            'unit' => '桶',
            'total' => '60.00',
        ]);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'rent')
            ->set('exp_unit', '年')
            ->set('exp_amount', '1200')
            ->call('submitExpense')
            ->assertHasNoErrors();

        // v5.1.0 R1：日常项目单位按用户覆盖值落库，数量留空默认 1；金额口径仍为填写值。
        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '房租',
            'category' => PurchaseRecord::CATEGORY_RENT,
            'qty' => '1.00',
            'unit' => '年',
            'total' => '1200.00',
        ]);
    }

    public function test_记账页不再显示毛利卡而首页有醒目记账入口(): void
    {
        Livewire::test(Ledger::class)
            ->assertSee('支出合计')
            ->assertDontSee('毛利');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('记一笔支出')
            ->assertSee(route('ledger.index'), false)
            ->assertSee('常用入口');
    }
}
