<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v5.1.0 R2/R3 手机验收回归。
 *
 * R2：底部 5 Tab 且首页指向 mobile.home。
 * R3：手机列表全部卡片式上下滑——源码与真实渲染均不得出现无 md: 前缀的
 * min-w-[...px] 强制横滑；桌面 md: 断点仍恢复原表格。
 */
class MobileV51AcceptanceTest extends TestCase
{
    use RefreshDatabase;

    /** 无条件最小宽度 = 手机横滑；md: 前缀只允许桌面使用。 */
    private const MOBILE_HORIZONTAL_SCROLL_PATTERN = '/(?<!md:)min-w-\[\d+px\]/';

    /** 源码读取助手。 */
    private function viewSource(string $relativePath): string
    {
        return (string) file_get_contents(resource_path('views/' . $relativePath));
    }

    /** 高频列表视图与桌面最小宽度。 */
    private function listViews(): array
    {
        return [
            'livewire/products/index.blade.php' => 'md:min-w-[1080px]',
            'livewire/ledger/index.blade.php' => 'md:min-w-[720px]',
            'livewire/customers/index.blade.php' => 'md:min-w-[720px]',
            'livewire/documents/index.blade.php' => 'md:min-w-[720px]',
        ];
    }

    public function test_手机底部导航为五Tab且首页高亮(): void
    {
        $layout = $this->viewSource('layouts/mobile.blade.php');

        $this->assertSame(5, substr_count($layout, 'class="mobile-tab '));
        $this->assertStringContainsString('grid grid-cols-5', $layout);
        $this->assertStringContainsString("request()->routeIs('mobile.home')", $layout);
        foreach (['>首页<', '>记账<', '>开单<', '>产品<', '>客户<'] as $label) {
            $this->assertStringContainsString($label, $layout);
        }

        $this->get(route('mobile.home'))
            ->assertOk()
            ->assertSee('首页')
            ->assertSee('mobile-tab-active text-brand-600', false)
            ->assertSee('href="' . route('mobile.home') . '"', false);
    }

    public function test_手机列表源码为卡片式且无强制横滑宽度(): void
    {
        $bindings = [
            'livewire/products/index.blade.php' => ['wire:click="delete({{ $p->id }})"'],
            'livewire/ledger/index.blade.php' => [
                "wire:click=\"deleteExpense({{ \$e->id }})\"",
                "wire:click=\"toggleStockDetail('{{ \$row['key'] }}')\"",
                "wire:click=\"openQuickConsumption({{ \$row['inventory_id'] }})\"",
                "wire:click=\"deletePurchaseFromStock({{ \$d['id'] }})\"",
                "wire:click=\"deleteConsumptionFromStock({{ \$d['id'] }})\"",
            ],
            'livewire/customers/index.blade.php' => ['wire:click="delete({{ $c->id }})"'],
            'livewire/documents/index.blade.php' => ['wire:click="delete({{ $doc->id }})"'],
        ];

        foreach ($this->listViews() as $view => $desktopWidth) {
            $source = $this->viewSource($view);

            $this->assertStringContainsString('block w-full min-w-0 text-left text-sm md:table', $source, $view);
            $this->assertStringContainsString('md:table-header-group', $source, $view);
            $this->assertStringContainsString('md:table-row-group', $source, $view);
            $this->assertStringContainsString('md:table-row', $source, $view);
            $this->assertStringContainsString('md:table-cell', $source, $view);
            $this->assertStringContainsString('flex flex-wrap items-center', $source, $view . ' 应为紧凑单行布局');
            $this->assertStringContainsString('md:hidden', $source, $view . ' 手机端应有专属信息行');
            $this->assertStringContainsString($desktopWidth, $source, $view);
            $this->assertStringContainsString('overflow-x-auto', $source, $view);
            $this->assertDoesNotMatchRegularExpression(
                self::MOBILE_HORIZONTAL_SCROLL_PATTERN,
                $source,
                $view . ' 仍有无条件 min-w-[...px]'
            );

            foreach ($bindings[$view] as $needle) {
                $this->assertStringContainsString($needle, $source, $view . ' 丢失绑定：' . $needle);
            }
        }
    }

    public function test_手机页面渲染无横滑表格且桌面页面恢复表格(): void
    {
        $mobileRoutes = [
            'mobile.products',
            'mobile.ledger',
            'mobile.customers',
            'mobile.documents',
        ];
        foreach ($mobileRoutes as $routeName) {
            $html = (string) $this->get(route($routeName))->assertOk()->getContent();
            $this->assertStringContainsString('mobile-shell', $html);
            if ($routeName === 'mobile.ledger') {
                // v5.3.0：支出明细始终显示（手机紧凑单行）；进出存表默认收起仍不渲染。
                $this->assertStringContainsString('id="section-stock"', $html);
                $this->assertStringContainsString('block w-full min-w-0 text-left text-sm md:table', $html);
                $this->assertStringNotContainsString('toggleStockDetail', $html);
            } else {
                $this->assertStringContainsString('block w-full min-w-0 text-left text-sm md:table', $html);
            }
            $this->assertStringContainsString('grid-cols-5', $html);
            $this->assertDoesNotMatchRegularExpression(
                self::MOBILE_HORIZONTAL_SCROLL_PATTERN,
                $html,
                $routeName . ' 渲染出手机横滑表格'
            );
        }

        foreach (['products.index', 'ledger.index', 'customers.index', 'documents.index'] as $routeName) {
            $html = (string) $this->get(route($routeName))->assertOk()->getContent();
            $this->assertStringContainsString('md:table', $html);
            $this->assertStringContainsString('md:table-header-group', $html);
            $this->assertDoesNotMatchRegularExpression(
                self::MOBILE_HORIZONTAL_SCROLL_PATTERN,
                $html,
                $routeName . ' 桌面表格仍带无条件最小宽度'
            );
        }
    }
}
