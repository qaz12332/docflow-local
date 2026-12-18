<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Livewire\Mobile\Home;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Inventory;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.3.0 验收：首页库存全量拖拽排序（与进出存同步）、记账支出明细始终显示且手机行紧凑、
 * 开单最近单据日期去时分秒且操作按钮归右。
 */
class MobileV53UiTest extends TestCase
{
    use RefreshDatabase;

    private function viewSource(string $relativePath): string
    {
        return (string) file_get_contents(resource_path('views/' . $relativePath));
    }

    /** 让当前 Request 伪装成 /m/ledger，验证手机路由下的组件行为。 */
    private function fakeMobileLedgerRoute(): void
    {
        $route = new Route('GET', 'm/ledger', fn () => null);
        $route->name('mobile.ledger');
        request()->setRouteResolver(fn () => $route);
    }

    public function test_首页库存速览展示全部库存且拖拽排序落库并与进出存同步(): void
    {
        $a = Inventory::create(['product_name' => '常用原料A', 'qty' => 100, 'unit' => 'kg']);
        $b = Inventory::create(['product_name' => '常用原料B', 'qty' => 50, 'unit' => 'kg']);
        $c = Inventory::create(['product_name' => '常用原料C', 'qty' => 5, 'unit' => 'kg']);

        $home = Livewire::test(Home::class)->call('toggleStockCard');
        $html = (string) $home->html();

        foreach (['常用原料A', '常用原料B', '常用原料C'] as $name) {
            $this->assertStringContainsString($name, $html, '首页库存速览应展示全部库存');
        }
        $this->assertStringContainsString('data-stock-drag-handle', $html);
        $this->assertStringContainsString('data-stock-id="' . $a->id . '"', $html);

        // 未手动排序时按库存量升序：C(5) → B(50) → A(100)
        $this->assertTrue(strpos($html, '常用原料C') < strpos($html, '常用原料B'));
        $this->assertTrue(strpos($html, '常用原料B') < strpos($html, '常用原料A'));

        // 拖动排序后落库：B → A → C
        $home->call('updateStockOrder', [$b->id, $a->id, $c->id]);

        $this->assertSame(0, $b->fresh()->sort_order);
        $this->assertSame(1, $a->fresh()->sort_order);
        $this->assertSame(2, $c->fresh()->sort_order);

        // 首页按手动顺序渲染
        $sorted = (string) Livewire::test(Home::class)->call('toggleStockCard')->html();
        $this->assertTrue(strpos($sorted, '常用原料B') < strpos($sorted, '常用原料A'));
        $this->assertTrue(strpos($sorted, '常用原料A') < strpos($sorted, '常用原料C'));

        // 记账页「进出存」按同一顺序
        $ledger = app(Ledger::class);
        $ledger->mount();
        $names = array_column($ledger->stockRows(), 'name');
        $this->assertSame(['常用原料B', '常用原料A', '常用原料C'], array_slice($names, 0, 3));
    }

    public function test_手机记账支出明细始终显示且日期不带时分秒(): void
    {
        PurchaseRecord::create([
            'record_date' => '2026-08-01',
            'category' => PurchaseRecord::CATEGORY_RENT,
            'product_name' => '手机明细测试租金',
            'qty' => 2,
            'unit' => '月',
            'unit_price' => 0,
            'total' => '300.00',
        ]);

        $this->fakeMobileLedgerRoute();
        $ledger = app(Ledger::class);
        $ledger->mount();
        $this->assertFalse($ledger->expenseFormOpen, '手机记账表单应默认收起');

        $html = (string) $this->get(route('mobile.ledger'))->assertOk()->getContent();

        // 表单折叠但支出明细始终可见
        $this->assertStringContainsString('手机明细测试租金', $html, '表单收起时支出明细仍应显示');
        $this->assertStringNotContainsString('wire:model.live="exp_amount"', $html, '记账表单仍默认收起');
        $this->assertStringContainsString('2026-08-01', $html);
        $this->assertStringNotContainsString('2026-08-01 00:00:00', $html, '日期不得带时分秒');

        $source = $this->viewSource('livewire/ledger/index.blade.php');
        // 手机行：品名(order-1) → 数量(order-2) → 日期(order-3, 仅手机) → 删除(order-4, 行末)
        $this->assertStringContainsString('order-2 shrink-0 px-0 py-0 text-xs text-slate-500', $source);
        $this->assertStringContainsString('order-3 shrink-0 px-0 py-0 text-[11px] tabular-nums text-slate-400 md:hidden', $source);
        $this->assertStringContainsString('order-4 shrink-0 px-0 py-0 md:order-none md:table-cell', $source);
        // 金额列手机端隐藏（hidden + md:table-cell），桌面表格保留
        $this->assertStringContainsString('class="hidden px-0 py-0 font-medium text-slate-800 md:table-cell', $source);
    }

    public function test_手机开单最近单据日期无时分秒且操作按钮在行末(): void
    {
        $customer = Customer::create([
            'name' => '测试客户', 'address' => '深圳', 'contact_name' => '李', 'phone' => '139',
        ]);
        Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-2026-9001',
            'title' => '报价',
            'customer_id' => $customer->id,
            'issued_date' => '2026-08-02',
            'data' => ['customer_name' => '测试客户', 'items' => []],
        ]);

        $html = (string) $this->get(route('mobile.documents'))->assertOk()->getContent();
        $this->assertStringContainsString('Q-2026-9001', $html);
        $this->assertStringContainsString('2026-08-02', $html);
        $this->assertStringNotContainsString('2026-08-02 00:00:00', $html, '单据日期不得带时分秒');
        $this->assertStringContainsString('aria-label="打印单据"', $html);

        $source = $this->viewSource('livewire/documents/index.blade.php');
        $this->assertStringNotContainsString('>打印</td>', $source, '重复的打印文字应移除');
        // 手机信息行(order-2, flex-1)之后紧跟操作图标(order-3, shrink-0) → 同一行末尾靠右
        $this->assertStringContainsString('order-2 min-w-0 flex-1 px-0 py-0 text-xs text-slate-500 md:hidden', $source);
        $this->assertStringContainsString('order-3 shrink-0 px-0 py-0 md:table-cell md:px-4 md:py-3', $source);
    }
}
