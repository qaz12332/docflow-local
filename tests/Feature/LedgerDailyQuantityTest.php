<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.1.0 R1：日常项目「数量 / 单位」能填、能存、能显示的行为回归。
 *
 * 严格守住财务红线：非原材料金额始终等于用户填写的 exp_amount，
 * 不按数量 × 单价计算；库存联动与原材料判断链不在本测试改动范围内。
 */
class LedgerDailyQuantityTest extends TestCase
{
    use RefreshDatabase;

    /** 保存一笔日常支出，返回写入的数据库行。 */
    private function submitDailyExpense(string $qty, string $unit, string $amount = '30'): PurchaseRecord
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'rent')
            ->set('exp_product', '日常采购')
            ->set('exp_qty', $qty)
            ->set('exp_unit', $unit)
            ->set('exp_amount', $amount)
            ->call('submitExpense')
            ->assertHasNoErrors();

        return PurchaseRecord::query()->where('product_name', '日常采购')->firstOrFail();
    }

    public function test_日常项目数量单位落库且金额不随数量变化(): void
    {
        $row = $this->submitDailyExpense('2', '桶', '30');

        $this->assertSame(PurchaseRecord::CATEGORY_RENT, $row->category);
        $this->assertSame('2.00', (string) $row->qty);
        $this->assertSame('桶', $row->unit);
        $this->assertSame('0.00', (string) $row->unit_price);
        $this->assertSame('30.00', (string) $row->total);
        $this->assertSame(0, Inventory::count(), '非原材料仍不得联动库存');
    }

    public function test_日常项目数量留空默认一且允许填零(): void
    {
        $blank = $this->submitDailyExpense('', '月', '88');
        $this->assertSame('1.00', (string) $blank->qty);
        $this->assertSame('月', $blank->unit);
        $this->assertSame('88.00', (string) $blank->total);

        PurchaseRecord::query()->where('product_name', '日常采购')->delete();
        $zero = $this->submitDailyExpense('0', '个', '12');
        $this->assertSame('0.00', (string) $zero->qty);
        $this->assertSame('12.00', (string) $zero->total);
    }

    public function test_日常项目数量填非数字或负数时被拦截且不写库(): void
    {
        foreach (['abc', '-1'] as $invalid) {
            Livewire::test(Ledger::class)
                ->call('selectQuickItem', 'rent')
                ->set('exp_product', '非法数量')
                ->set('exp_qty', $invalid)
                ->set('exp_amount', '30')
                ->call('submitExpense')
                ->assertHasErrors('exp_qty');
        }

        $this->assertSame(0, PurchaseRecord::count());
    }

    public function test_明细显示日常项目实际数量且历史零数量仍显示破折号(): void
    {
        $row = $this->submitDailyExpense('3', '箱', '45');

        Livewire::test(Ledger::class)
            ->assertSeeHtml('3.00')
            ->assertSeeHtml('箱')
            ->assertSeeHtml('¥45.00');

        // 历史 qty=0 的老记录不显示数量，保持原有「—」观感。
        $row->update(['qty' => 0, 'unit' => null]);
        $this->assertStringContainsString(
            '@else — @endif',
            (string) file_get_contents(resource_path('views/livewire/ledger/index.blade.php'))
        );

        Livewire::test(Ledger::class)->assertSeeHtml(' — ');
    }

    public function test_日常项目金额可记零元并在明细显示为零点零零(): void
    {
        $row = $this->submitDailyExpense('1', '个', '0');

        $this->assertSame('0.00', (string) $row->total);
        $this->assertSame('0.00', (string) $row->unit_price);
        $this->assertSame(0, Inventory::count(), '零元日常项目仍不得联动库存');

        Livewire::test(Ledger::class)
            ->assertSeeHtml('日常采购')
            ->assertSeeHtml('¥0.00');
    }

    public function test_日常项目金额为负数时被拦截且不写库(): void
    {
        foreach (['-1', '-0.01'] as $invalid) {
            Livewire::test(Ledger::class)
                ->call('selectQuickItem', 'rent')
                ->set('exp_product', '负金额日常')
                ->set('exp_amount', $invalid)
                ->call('submitExpense')
                ->assertHasErrors('exp_amount');
        }

        $this->assertSame(0, PurchaseRecord::count());
    }

    public function test_原材料采购金额与库存口径不受影响(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', '硫酸')
            ->set('exp_qty', '10')
            ->set('exp_unit', 'kg')
            ->set('exp_price', '5')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '硫酸',
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'qty' => '10.00',
            'unit' => 'kg',
            'unit_price' => '5.00',
            'total' => '50.00',
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_name' => '硫酸',
            'qty' => '10.00',
            'unit' => 'kg',
        ]);
    }
}
