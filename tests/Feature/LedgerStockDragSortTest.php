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
 * v5.11.0：记账页「进出存」电脑 + 手机都支持拖拽排序（与首页「库存速览」共用 inventories.sort_order）。
 */
class LedgerStockDragSortTest extends TestCase
{
    use RefreshDatabase;

    public function test_进出存渲染拖拽手柄与数据属性(): void
    {
        $a = Inventory::create(['product_name' => '原料A', 'qty' => 10, 'unit' => 'kg']);
        $b = Inventory::create(['product_name' => '原料B', 'qty' => 20, 'unit' => 'kg']);

        $html = Livewire::test(Ledger::class)->html();

        $this->assertStringContainsString('data-stock-list', $html);
        $this->assertStringContainsString('data-stock-row', $html);
        $this->assertStringContainsString('data-stock-id="' . $a->id . '"', $html);
        $this->assertStringContainsString('data-stock-id="' . $b->id . '"', $html);
        $this->assertStringContainsString('data-stock-drag-handle', $html);
        $this->assertStringContainsString('拖动 ≡ 可调整顺序', $html);
    }

    public function test_无库存历史行不显示手柄(): void
    {
        // 只有进货记录、没有 Inventory 行的历史品名：进出存仍显示该行，但不给拖动手柄
        PurchaseRecord::create([
            'record_date' => now()->toDateString(),
            'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'product_name' => '历史品名',
            'qty' => 3, 'unit' => 'kg', 'unit_price' => 1, 'total' => 3,
        ]);

        $html = Livewire::test(Ledger::class)->html();

        $this->assertStringContainsString('历史品名', $html, '历史进货品名仍出现在进出存');
        $this->assertStringNotContainsString('data-stock-drag-handle', $html);
        $this->assertStringNotContainsString('data-stock-row', $html);
        $this->assertStringNotContainsString('拖动 ≡ 可调整顺序', $html);
    }

    public function test_记账页updateStockOrder落库并改变进出存顺序(): void
    {
        $a = Inventory::create(['product_name' => '原料A', 'qty' => 10, 'unit' => 'kg']);
        $b = Inventory::create(['product_name' => '原料B', 'qty' => 20, 'unit' => 'kg']);
        $c = Inventory::create(['product_name' => '原料C', 'qty' => 30, 'unit' => 'kg']);

        Livewire::test(Ledger::class)->call('updateStockOrder', [$c->id, $a->id, $b->id]);

        $this->assertSame(0, $c->fresh()->sort_order);
        $this->assertSame(1, $a->fresh()->sort_order);
        $this->assertSame(2, $b->fresh()->sort_order);

        $rows = Livewire::test(Ledger::class)->instance()->stockRows();
        $this->assertSame(['原料C', '原料A', '原料B'], array_column($rows, 'name'));
    }

    public function test_updateStockOrder对空数组与非法值安全忽略(): void
    {
        $a = Inventory::create(['product_name' => '原料A', 'qty' => 10, 'unit' => 'kg']);

        Livewire::test(Ledger::class)->call('updateStockOrder', []);
        Livewire::test(Ledger::class)->call('updateStockOrder', ['abc', null, '', -1]);

        $this->assertNull($a->fresh()->sort_order, '非法/空数组不应改动任何库存排序');
    }

    public function test_首页与记账页共享同一排序(): void
    {
        $a = Inventory::create(['product_name' => '原料A', 'qty' => 10, 'unit' => 'kg']);
        $b = Inventory::create(['product_name' => '原料B', 'qty' => 20, 'unit' => 'kg']);
        $c = Inventory::create(['product_name' => '原料C', 'qty' => 30, 'unit' => 'kg']);

        // 首页 updateStockOrder（旧方法行为不变）→ 记账页进出存同步
        Livewire::test(Home::class)->call('updateStockOrder', [$b->id, $c->id, $a->id]);

        $this->assertSame(0, $b->fresh()->sort_order);
        $this->assertSame(1, $c->fresh()->sort_order);
        $this->assertSame(2, $a->fresh()->sort_order);

        $ledger = app(Ledger::class);
        $ledger->mount();
        $this->assertSame(['原料B', '原料C', '原料A'], array_column($ledger->stockRows(), 'name'));

        // 记账页 updateStockOrder → 首页库存速览同步
        Livewire::test(Ledger::class)->call('updateStockOrder', [$a->id, $b->id, $c->id]);

        $homeHtml = (string) Livewire::test(Home::class)->call('toggleStockCard')->html();

        $this->assertTrue(strpos($homeHtml, '原料A') < strpos($homeHtml, '原料B'), '首页应按记账页新顺序展示 A → B');
        $this->assertTrue(strpos($homeHtml, '原料B') < strpos($homeHtml, '原料C'), '首页应按记账页新顺序展示 B → C');
    }
}
