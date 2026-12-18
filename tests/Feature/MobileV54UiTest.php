<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v5.4.0 手机列表 UI 统一：记账「进出存」、产品、客户三处改为
 * 1~2 行紧凑版式，操作/资料图标放最右（与记账明细、开单列表一致）。
 */
class MobileV54UiTest extends TestCase
{
    use RefreshDatabase;

    private function viewSource(string $relativePath): string
    {
        return (string) file_get_contents(resource_path('views/' . $relativePath));
    }

    public function test_产品与客户列表手机行改为两行网格且图标在最右(): void
    {
        foreach (['livewire/products/index.blade.php', 'livewire/customers/index.blade.php'] as $view) {
            $source = $this->viewSource($view);
            $this->assertStringContainsString('grid grid-cols-[minmax(0,1fr)_auto] items-center', $source, $view . ' 手机行应为两列网格');
            $this->assertStringContainsString('md:table-row', $source, $view . ' 桌面需恢复表格行');
            $this->assertStringContainsString('justify-self-end', $source, $view . ' 图标应贴最右');

            // meta 行不再占满整行（w-full），否则会挤掉图标到下一行
            $this->assertStringNotContainsString('order-3 w-full', $source, $view . ' meta 行不应再 w-full');
            $this->assertMatchesRegularExpression('/order-3 min-w-0[^"]*md:order-none md:table-cell/', $source, $view . ' meta 行应占左并可收缩');
        }

        // 产品页：资料td + 文件顺序（品名 → 价格 → meta → 资料）
        $products = $this->viewSource('livewire/products/index.blade.php');
        $this->assertStringContainsString('order-4 shrink-0 justify-self-end px-0 py-0 md:order-none md:table-cell', $products);

        // 客户页：编辑/删除图标td贴右
        $customers = $this->viewSource('livewire/customers/index.blade.php');
        $this->assertStringContainsString('order-4 shrink-0 justify-self-end px-0 py-0 md:order-none md:table-cell', $customers);
    }

    public function test_进出存手机行两行紧凑且领料在最右(): void
    {
        $source = $this->viewSource('livewire/ledger/index.blade.php');

        $this->assertStringContainsString('grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3', $source);
        // 手机端不再显示「品名 / 本期进货量 / …」的 5 行小标签
        $this->assertStringContainsString("进 {{ number_format(\$row['in_qty'], 2) }} · 领 {{ number_format(\$row['out_qty'], 2) }}", $source);
        $this->assertStringContainsString('order-2 shrink-0 justify-self-end', $source, '当前剩余应贴第一行右侧');
        $this->assertStringContainsString('order-4 shrink-0 justify-self-end', $source, '领料按钮应贴最右');
        $this->assertStringContainsString('order-3 min-w-0 px-0 py-0 text-xs text-slate-500', $source, '进/领数量应在第二行左侧');
        // 原本的五个 mobile-field-label 小标签已从进出存行移除
        $this->assertStringNotContainsString('mobile-field-label md:hidden">品名', $source);
        $this->assertStringNotContainsString('mobile-field-label md:hidden">本期进货量', $source);
        $this->assertStringNotContainsString('mobile-field-label md:hidden">本期领走量', $source);
        $this->assertStringNotContainsString('mobile-field-label md:hidden">当前剩余', $source);

        // 关键绑定保留
        $this->assertStringContainsString("wire:click=\"toggleStockDetail('{{ \$row['key'] }}')\"", $source);
        $this->assertStringContainsString("wire:click=\"openQuickConsumption({{ \$row['inventory_id'] }})\"", $source);
    }

    public function test_产品说明书标签手机端无背景加粗加深且桌面保持胶囊(): void
    {
        $products = $this->viewSource('livewire/products/index.blade.php');
        $this->assertStringContainsString('inline-flex items-center text-[11px] font-bold leading-4 text-brand-800', $products);
        $this->assertStringNotContainsString('rounded-full bg-brand-50 px-', $products, '手机端不应再有圆角浅底');
        $this->assertStringContainsString('md:rounded-full md:bg-brand-50', $products, '桌面保留胶囊样式');

        $links = $this->viewSource('components/file-preview-links.blade.php');
        $this->assertStringContainsString('inline-flex shrink-0 items-center text-xs font-bold text-brand-800', $links);
        $this->assertStringContainsString('md:rounded-full md:bg-brand-50', $links);
    }

    public function test_桌面进出存当前剩余放大且进领数量缩小(): void
    {
        $source = $this->viewSource('livewire/ledger/index.blade.php');

        $this->assertStringContainsString('md:text-lg md:font-bold', $source, '当前剩余桌面应放大加粗');
        $this->assertStringContainsString('order-3 min-w-0 px-0 py-0 text-xs text-slate-500 md:order-none md:table-cell md:px-5 md:py-3 md:text-right', $source, '本期进货量桌面应为小号');
        $this->assertStringContainsString('hidden px-0 py-0 text-right text-xs text-amber-600 md:table-cell md:px-5 md:py-3', $source, '本期领走量桌面应为小号');
    }
}
