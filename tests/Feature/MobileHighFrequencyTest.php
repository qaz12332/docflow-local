<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v3.3.0 手机高频场景优化回归测试。
 *
 * 只断言视图层结构（卡片式双形态、字段名标签、固定底栏、长名称防护、数字键盘）
 * 与既有 wire 绑定未被改动；不触碰任何业务逻辑、数据契约或 PHP 组件方法。
 */
class MobileHighFrequencyTest extends TestCase
{
    use RefreshDatabase;

    /** 明细行已改为卡片式的视图（5 种单据 + 订单 + 说明书/SDS 小表）。 */
    private const CARD_VIEWS = [
        'livewire/documents/forms/quotation.blade.php',
        'livewire/documents/forms/delivery.blade.php',
        'livewire/documents/forms/contract.blade.php',
        'livewire/documents/forms/statement.blade.php',
        'livewire/documents/forms/purchase.blade.php',
        'livewire/documents/forms/manual.blade.php',
        'livewire/documents/forms/msds.blade.php',
        'livewire/orders/form.blade.php',
    ];

    /** 源码读取助手。 */
    private function viewSource(string $relativePath): string
    {
        return (string) file_get_contents(resource_path('views/' . $relativePath));
    }

    public function test_明细表具备手机卡片与桌面表格双形态(): void
    {
        foreach (self::CARD_VIEWS as $view) {
            $source = $this->viewSource($view);

            $this->assertStringContainsString('block w-full min-w-0 md:table', $source, $view);
            $this->assertStringContainsString('hidden md:table-header-group', $source, $view);
            $this->assertStringContainsString('block md:table-row-group', $source, $view);
            $this->assertStringContainsString('md:table-row', $source, $view);
            $this->assertStringContainsString('md:table-cell', $source, $view);
            $this->assertStringContainsString('mobile-field-label md:hidden', $source, $view);
            $this->assertStringContainsString('absolute right-2 top-2', $source, $view);
            $this->assertStringContainsString('overflow-x-auto', $source, $view);
        }
    }

    public function test_卡片改造未改动任何绑定路径与删除方法(): void
    {
        // 逐视图断言用户最关心的高频绑定仍然存在（卡片化只加 class，不改路径）
        $mustHave = [
            'livewire/documents/forms/quotation.blade.php' => ['data.items.{{ $i }}.name', 'data.items.{{ $i }}.qty', "removeItem('items', {{ \$i }})"],
            'livewire/documents/forms/delivery.blade.php' => ['data.items.{{ $i }}.name', 'data.items.{{ $i }}.price', "removeItem('items', {{ \$i }})"],
            'livewire/documents/forms/contract.blade.php' => ['data.items.{{ $i }}.name', 'data.items.{{ $i }}.price'],
            'livewire/documents/forms/statement.blade.php' => ['data.items.{{ $i }}.order_no', 'applyProduct({{ $i }}'],
            'livewire/documents/forms/purchase.blade.php' => ['data.items.{{ $i }}.name', 'data.items.{{ $i }}.remark'],
            'livewire/documents/forms/manual.blade.php' => ['data.conditions.{{ $i }}.project', "addItem('conditions')"],
            'livewire/documents/forms/msds.blade.php' => ['data.components.{{ $i }}.name', 'removeItem(\'components\', {{ $i }})'],
            'livewire/orders/form.blade.php' => ['items.{{ $i }}.product_name', 'items.{{ $i }}.unit_price', 'removeItem({{ $i }})'],
        ];

        foreach ($mustHave as $view => $needles) {
            $source = $this->viewSource($view);
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $source, $view . ' 丢失绑定：' . $needle);
            }
            // 卡片化不能重复生成删除按钮（会导致 wire:click 双触发）
            $this->assertSame(
                substr_count($source, 'wire:click="removeItem'),
                substr_count($source, 'class="absolute right-2 top-2'),
                $view . ' 删除单元格与按钮数量应一致'
            );
        }
    }

    public function test_记账与开单的金额数量输入使用数字键盘(): void
    {
        foreach (array_merge(self::CARD_VIEWS, ['livewire/ledger/index.blade.php']) as $view) {
            if (str_ends_with($view, 'msds.blade.php')) {
                continue; // SDS 表单无金额/数量输入
            }
            $this->assertStringContainsString('inputmode="decimal"', $this->viewSource($view), $view);
        }

        $ledger = $this->viewSource('livewire/ledger/index.blade.php');
        foreach (['wire:model.live="exp_amount"', 'wire:model.live="exp_qty"', 'wire:model="quickConsumeQty"'] as $needle) {
            $this->assertStringContainsString($needle, $ledger);
        }
    }

    public function test_记账页有手机分区导航与常用项目锚点(): void
    {
        $ledger = $this->viewSource('livewire/ledger/index.blade.php');

        foreach (['id="section-expense"', 'id="section-quick-items"', 'id="section-stock"'] as $anchor) {
            $this->assertStringContainsString($anchor, $ledger);
        }
        foreach (['href="#section-expense"', 'href="#section-quick-items"', 'href="#section-stock"'] as $link) {
            $this->assertStringContainsString($link, $ledger);
        }
        $this->assertStringContainsString('sticky top-0 z-10', $ledger);
        $this->assertLessThan(
            strpos($ledger, 'id="section-stock"'),
            strpos($ledger, 'id="section-expense"'),
            '记一笔支出仍须在进/出/存之前'
        );

        $this->get(route('ledger.index'))
            ->assertOk()
            ->assertSeeHtml('id="section-quick-items"')
            ->assertSeeHtml('href="#section-stock"');
    }

    public function test_主按钮在手机固定底部且桌面恢复原位(): void
    {
        $forms = [
            'livewire/documents/form.blade.php',
            'livewire/orders/form.blade.php',
            'livewire/customers/form.blade.php',
            'livewire/products/form.blade.php',
            'livewire/settings.blade.php',
        ];
        foreach ($forms as $view) {
            $source = $this->viewSource($view);
            $this->assertStringContainsString('mobile-action-bar', $source, $view);
            $this->assertStringContainsString('fixed bottom-0 inset-x-0 z-40', $source, $view);
            $this->assertStringContainsString('md:static', $source, $view);
            $this->assertStringContainsString('env(safe-area-inset-bottom)', $source, $view);
        }

        // v5.12.0：去掉重复的「保存并打印」，只留「保存」+ 新窗口「打印 / 导出 PDF」
        $this->assertSame(0, substr_count($this->viewSource('livewire/documents/form.blade.php'), 'wire:click="saveAndPrint"'));
        $docForm = $this->viewSource('livewire/documents/form.blade.php');
        $this->assertStringContainsString('打印 / 导出 PDF', $docForm);
        $this->assertStringContainsString('target="_blank"', $docForm);
        $this->assertSame(1, substr_count($this->viewSource('livewire/orders/form.blade.php'), 'wire:submit.prevent="save"'));
        $this->assertSame(1, substr_count($this->viewSource('livewire/settings.blade.php'), 'wire:click="save"'));
        $this->assertSame(1, substr_count($this->viewSource('livewire/products/form.blade.php'), 'wire:submit.prevent="saveAndContinue"'));
    }

    public function test_长名称防护覆盖名称标题与文件名(): void
    {
        $views = [
            'livewire/customers/index.blade.php' => ['$c->name', 'truncate'],
            'livewire/products/index.blade.php' => ['$p->name', 'truncate'],
            'livewire/documents/index.blade.php' => ['$doc->title', 'title='],
            'livewire/orders/index.blade.php' => ['$o->customer?->name', 'title='],
            'livewire/files/index.blade.php' => ['$file->file_name', 'truncate'],
            'livewire/customers/show.blade.php' => ['$customer->name', 'title='],
            'livewire/products/show.blade.php' => ['$product->name', 'title='],
            'livewire/financial-report.blade.php' => ['$e->product_name', 'truncate'],
            'livewire/ledger/index.blade.php' => ['$e->product_name', 'truncate'],
            'livewire/backups/index.blade.php' => ['$b[\'file\']', 'truncate'],
        ];
        foreach ($views as $view => $needles) {
            $source = $this->viewSource($view);
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $source, $view . ' 缺少 ' . $needle);
            }
            $this->assertStringContainsString('truncate', $source, $view);
            $this->assertStringContainsString('title=', $source, $view);
        }
    }

    public function test_样式层包含卡片标签与长名称工具类(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        foreach (['.mobile-field-label', '.long-name', '.long-name-cell', '.mobile-action-bar',
                  'md:hidden'] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function test_版本号已升级且页面可见(): void
    {
        // 版本随每次发布递增：v5.12.0 为入库勾选统一与打印按钮精简，页面底部需同步可见。
        $this->assertSame('5.12.0', config('version.app'));
        $this->get(route('dashboard'))->assertOk()->assertSee('v5.12.0');
    }
}
