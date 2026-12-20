<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v1.7.0 T03（R4/R3）：支出合计卡月/季/年切换 + 8 类白名单校验守卫。
 *
 * 红线：切换只影响这张卡；filterFrom/filterTo、原 $expense 口径、三个导出与财务报表零改动。
 */
class LedgerExpenseCardTest extends TestCase
{
    use RefreshDatabase;

    /** 首屏默认月度、仍是单卡、显示期内总计与按金额降序的分类预览。 */
    public function test_支出卡默认月度单卡含切换与分类预览(): void
    {
        $today = now()->toDateString();
        PurchaseRecord::create([
            'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '房租', 'qty' => 0, 'unit' => null, 'unit_price' => 0, 'total' => '200.00',
        ]);
        PurchaseRecord::create([
            'record_date' => $today, 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '硫酸', 'qty' => 5, 'unit' => 'kg', 'unit_price' => 100, 'total' => '500.00',
        ]);

        $component = Livewire::test(Ledger::class)
            ->assertSee('支出合计')
            ->assertSeeHtml('wire:click="setExpensePeriod(\'month\')"')
            ->assertSeeHtml('wire:click="setExpensePeriod(\'quarter\')"')
            ->assertSeeHtml('wire:click="setExpensePeriod(\'year\')"')
            ->assertSeeHtml('¥700.00')
            ->assertSee('原材料化学品')
            ->assertSee('房租');

        $breakdown = $component->instance()->categoryBreakdown();
        $this->assertSame('month', $breakdown['period']);
        $this->assertEquals(700, $breakdown['total']);
        $this->assertCount(2, $breakdown['rows']);
        $this->assertSame('raw_material', $breakdown['rows'][0]['code']);
        $this->assertEquals(500, $breakdown['rows'][0]['amount']);
        $this->assertEquals(71.4, $breakdown['rows'][0]['percent']);
        $this->assertEquals(28.6, $breakdown['rows'][1]['percent']);
        $this->assertEquals(700, collect($breakdown['rows'])->sum('amount'));
    }

    /** 月=本月1号、季=本季首月1号、年=本年1月1号，上界统一今天 23:59:59；非法值回落月度。 */
    public function test_月季年至今区间与非法值回落(): void
    {
        $component = Livewire::test(Ledger::class);
        $todayEnd = now()->format('Y-m-d') . ' 23:59:59';

        [$from, $to] = $component->instance()->expensePeriodRange();
        $this->assertSame(now()->startOfMonth()->format('Y-m-d') . ' 00:00:00', $from);
        $this->assertSame($todayEnd, $to);

        $component->call('setExpensePeriod', 'quarter')->assertSet('expensePeriod', 'quarter');
        [$from, $to] = $component->instance()->expensePeriodRange();
        $this->assertSame(now()->startOfQuarter()->format('Y-m-d') . ' 00:00:00', $from);
        $this->assertSame($todayEnd, $to);

        $component->call('setExpensePeriod', 'year')->assertSet('expensePeriod', 'year');
        [$from, $to] = $component->instance()->expensePeriodRange();
        $this->assertSame(now()->startOfYear()->format('Y-m-d') . ' 00:00:00', $from);
        $this->assertSame($todayEnd, $to);

        $component->call('setExpensePeriod', 'bogus')->assertSet('expensePeriod', 'month');
    }

    /** 区间过滤真实生效：本期记录计入、去年记录不计入本期（含旧 code 展示兼容）。 */
    public function test_区间过滤生效且旧类别展示原名(): void
    {
        PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_UTILITIES,
            'product_name' => '水电', 'total' => '30.00',
        ]);
        PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_SUPPLIES,
            'product_name' => '日常耗材', 'total' => '20.00',
        ]);
        PurchaseRecord::create([
            'record_date' => now()->subYear()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '去年房租', 'total' => '999.00',
        ]);

        $component = Livewire::test(Ledger::class)->call('setExpensePeriod', 'year');
        $breakdown = $component->instance()->categoryBreakdown();
        $labels = collect($breakdown['rows'])->pluck('label')->all();

        $this->assertSame('year', $breakdown['period']);
        $this->assertEquals(50, $breakdown['total']);
        $this->assertContains('水电', $labels);
        $this->assertContains('日常用品', $labels);
        $this->assertNotContains('999.00', $labels);
        // 红线：支出明细表仍按原 filterFrom/filterTo 全表口径显示去年的记录，卡片切换不影响它。
        // 明细表金额经 number_format 渲染（¥ + 千分位），只匹配数字文本避免 ¥ 前缀/编码差异造成脆断。
        $component->assertSee('999.00');
    }

    /** 切卡不写 filterFrom/filterTo，原 $expense 全表口径与导出 CSV 均不受影响。 */
    public function test_切卡不污染筛选且导出口径零变(): void
    {
        PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '本月房租', 'total' => '100.00',
        ]);
        PurchaseRecord::create([
            'record_date' => now()->subYear()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '去年房租', 'total' => '50.00',
        ]);

        $component = Livewire::test(Ledger::class)
            ->assertSet('filterFrom', '')
            ->assertSet('filterTo', '')
            ->call('setExpensePeriod', 'year')
            ->assertSet('expensePeriod', 'year')
            ->assertSet('filterFrom', '')
            ->assertSet('filterTo', '')
            ->assertSeeHtml('wire:model.live="filterFrom"')
            ->assertSeeHtml('wire:model.live="filterTo"')
            ->call('setExpensePeriod', 'quarter')
            ->call('setExpensePeriod', 'month')
            ->assertSet('filterFrom', '')
            ->assertSet('filterTo', '');

        // 原 $expense 口径（filterFrom/filterTo 均空 = 全表）仍是 150，与卡片区间总额无关。
        $this->assertEquals(150, (float) PurchaseRecord::query()->sum('total'));

        $response = $component->instance()->exportExpenseCsv();
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();
        $this->assertStringContainsString('100.00', $csv);
        $this->assertStringContainsString('50.00', $csv);
        $this->assertStringContainsString('去年房租', $csv);
    }

    /** R3：8 类白名单校验生效；v5.8.0 起勾选入库按勾选值保存（package 勾 true → inventory=1）；旧 code 被拒。 */
    public function test_八类白名单校验且勾选入库按值保存(): void
    {
        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->set('qiName', '包装费')
            ->set('qiCategory', PurchaseRecord::CATEGORY_PACKAGE)
            ->set('qiInventory', true)
            ->call('saveQuickItem')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('quick_expense_items', [
            'name' => '包装费',
            'category' => 'package',
            'inventory' => 1,
        ]);

        Livewire::test(Ledger::class)
            ->call('openNewQuickItem')
            ->set('qiName', '水电费')
            ->set('qiCategory', PurchaseRecord::CATEGORY_UTILITIES)
            ->call('saveQuickItem')
            ->assertHasErrors('qiCategory');

        $this->assertDatabaseMissing('quick_expense_items', ['name' => '水电费']);
    }
}
