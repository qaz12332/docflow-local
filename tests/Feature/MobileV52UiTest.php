<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Livewire\Mobile\Home;
use App\Livewire\Products;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.2.0 增量验收：手机首页库存速览卡、记账页渐进披露与金额 0、
 * 产品页资料就地下载，以及桌面页 / 开单页零回归的结构契约。
 *
 * 沿用 MobileHighFrequencyTest 的风格：视图源码断言守契约，Livewire::test 验行为。
 */
class MobileV52UiTest extends TestCase
{
    use RefreshDatabase;

    /** 读取 Blade 源码，防止折叠改造误删 wire 绑定与响应式 class。 */
    private function viewSource(string $relativePath): string
    {
        return (string) file_get_contents(resource_path('views/' . $relativePath));
    }

    /** 读取 PHP 源码，检查组件属性默认值与门控语句。 */
    private function phpSource(string $relativePath): string
    {
        return (string) file_get_contents(base_path($relativePath));
    }

    /** 造一份挂到产品上的资料（多对多），复用 v2.3.0 测试的数据形态。 */
    private function attachFile(Product $product, string $name, string $path, string $type): ProductFile
    {
        $file = ProductFile::create([
            'file_name' => $name,
            'file_path' => $path,
            'file_type' => $type,
            'file_size' => 204800,
        ]);
        $product->files()->attach($file->id);

        return $file;
    }

    /** 让当前 Request 伪装成 /m/ledger，便于直接调用组件 mount() 验证路由门控。 */
    private function fakeMobileLedgerRoute(): void
    {
        $route = new Route('GET', 'm/ledger', fn () => null);
        $route->name('mobile.ledger');
        request()->setRouteResolver(fn () => $route);
    }

    public function test_手机首页库存速览默认收起且显示预警数字(): void
    {
        $componentSource = $this->phpSource('app/Livewire/Mobile/Home.php');
        $this->assertStringContainsString('public bool $stockCardOpen = false;', $componentSource);
        $this->assertStringContainsString('public function toggleStockCard(): void', $componentSource);
        $this->assertStringNotContainsString(
            'stockCardOpen',
            $this->phpSource('app/Livewire/Dashboard.php'),
            '手机折叠态不得污染桌面 Dashboard 组件'
        );

        $source = $this->viewSource('mobile/home.blade.php');
        foreach ([
            "wire:click=\"toggleStockCard\"",
            '库存速览',
            '缺货 <span',
            '低库存 <span',
            '{{ $outCount }}',
            '{{ $lowCount }}',
            'min-h-11',
            'font-semibold tabular-nums',
            'transition-transform duration-150',
            '库存充足，暂无缺货或偏低项目。',
            '查看全部 →',
            "route('mobile.ledger') }}#section-stock",
            "\$inv->filter(fn (array \$i)",
        ] as $needle) {
            $this->assertStringContainsString($needle, $source, '库存速览源码缺少：' . $needle);
        }

        Inventory::create(['product_name' => '断货品', 'qty' => 0, 'unit' => 'kg']);
        Inventory::create(['product_name' => '偏低品', 'qty' => 5, 'unit' => 'kg']);
        Inventory::create(['product_name' => '充足品', 'qty' => 50, 'unit' => 'kg']);

        $home = Livewire::test(Home::class)
            ->assertSet('stockCardOpen', false)
            ->assertSee('库存速览')
            ->assertDontSeeHtml('查看全部 →');

        $html = (string) $home->html();
        $this->assertMatchesRegularExpression('/缺货\s*<span[^>]*>1<\/span>/', $html);
        $this->assertMatchesRegularExpression('/低库存\s*<span[^>]*>1<\/span>/', $html);

        $home->call('toggleStockCard')
            ->assertSet('stockCardOpen', true)
            ->assertSee('查看全部 →')
            ->assertSee('断货品')
            ->assertSee('充足品')
            ->assertSeeHtml('#section-stock');
    }

    public function test_库存为空时展开显示空态文案(): void
    {
        Livewire::test(Home::class)
            ->assertSet('stockCardOpen', false)
            ->call('toggleStockCard')
            ->assertSet('stockCardOpen', true)
            ->assertSee('库存充足，暂无缺货或偏低项目。');
    }

    public function test_记账折叠属性桌面默认展开且手机mount收起(): void
    {
        $ledgerSource = $this->phpSource('app/Livewire/Ledger.php');
        foreach ([
            'public bool $expenseFormOpen = true;',
            'public bool $stockSectionOpen = true;',
            "if (request()->routeIs('mobile.ledger')) {",
            "\$this->expenseFormOpen = false;",
            "\$this->stockSectionOpen = false;",
            "\$rules['exp_amount'] = 'required|numeric|min:0';",
            "\$rules['exp_qty'] = 'required|numeric|min:0.0001';",
        ] as $needle) {
            $this->assertStringContainsString($needle, $ledgerSource, 'Ledger.php 缺少：' . $needle);
        }

        $desktop = app(Ledger::class);
        $this->assertTrue($desktop->expenseFormOpen, '桌面默认必须展开支出表单');
        $this->assertTrue($desktop->stockSectionOpen, '桌面默认必须展开进出存表');
        $desktop->mount();
        $this->assertTrue($desktop->expenseFormOpen);
        $this->assertTrue($desktop->stockSectionOpen);

        $this->fakeMobileLedgerRoute();
        $mobile = app(Ledger::class);
        $mobile->mount();
        $this->assertFalse($mobile->expenseFormOpen, '手机首屏表单应收起');
        $this->assertFalse($mobile->stockSectionOpen, '手机首屏进出存应收起');
        $mobile->selectQuickItem('rent');
        $this->assertTrue($mobile->expenseFormOpen, '点快捷项应展开表单');
        $this->assertFalse($mobile->stockSectionOpen, '点快捷项不影响进出存折叠态');

        $this->get(route('mobile.ledger'))
            ->assertOk()
            ->assertSeeHtml('id="section-quick-items"')
            ->assertSeeHtml('当前剩余')
            ->assertSeeHtml('hidden md:flex')
            ->assertDontSeeHtml('wire:model.live="exp_amount"');
    }

    public function test_手机CTA与桌面响应式class契约未被删除(): void
    {
        $source = $this->viewSource('livewire/ledger/index.blade.php');
        foreach ([
            'border md:border-2',
            'px-3 py-3 md:px-5 md:py-4',
            'text-base md:text-lg',
            'p-3 md:p-5',
            "\$set('expenseFormOpen', true)",
            "\$set('expenseFormOpen', false)",
            "\$toggle('stockSectionOpen')",
            'transition-transform duration-150',
            'scroll-mt-24',
            '当前剩余 {{ count($stockRows) }} 项',
            '@if($expenseFormOpen)',
            '@if($stockSectionOpen)',
            'sticky top-0 z-10',
            'inputmode="decimal"',
            'id="section-quick-items"',
            "wire:click=\"selectQuickItem('{{ \$key }}')\"",
            "wire:click=\"deleteExpense({{ \$e->id }})\"",
            "wire:click=\"toggleStockDetail('{{ \$row['key'] }}')\"",
            "wire:click=\"openQuickConsumption({{ \$row['inventory_id'] }})\"",
            "wire:model.live=\"stockFrom\"",
        ] as $needle) {
            $this->assertStringContainsString($needle, $source, '记账页源码缺少：' . $needle);
        }
        $this->assertStringContainsString('md:hidden', $source, '主 CTA/收起/chevron 必须有手机专属标记');
        $this->assertLessThan(
            strpos($source, '@if($expenseFormOpen)'),
            strpos($source, 'id="section-quick-items"'),
            '快捷项必须留在折叠区之外'
        );

        // 桌面端仍是全展开的原表格形态。
        $this->get(route('ledger.index'))
            ->assertOk()
            ->assertSeeHtml('wire:model.live="exp_amount"')
            ->assertSeeHtml('wire:model.live="stockFrom"')
            ->assertSeeHtml('md:border-2');
    }

    public function test_产品资料列手机就地下载且开单页标杆未改(): void
    {
        $source = $this->viewSource('livewire/products/index.blade.php');
        foreach ([
            'order-4 shrink-0 justify-self-end px-0 py-0 md:order-none md:table-cell md:px-4 md:py-3',
            'flex flex-wrap items-center gap-1 justify-end',
            'hidden md:inline text-slate-400',
            'aria-label="预览 {{ $file->file_name }}"',
            'target="_blank"',
            "wire:click=\"delete({{ \$p->id }})\"",
        ] as $needle) {
            $this->assertStringContainsString($needle, $source, '产品页资料列缺少：' . $needle);
        }
        $this->assertStringNotContainsString('wire:click="download', $source, '资料列不得新增 wire 动作');
        $this->assertStringNotContainsString('download="{{ $file->file_name }}"', $source, '产品列表不再提供下载入口');

        $documents = $this->viewSource('livewire/documents/index.blade.php');
        foreach (['order-3 shrink-0', 'act-pill act-pill-icon act-pill-brand', 'act-pill act-pill-icon act-pill-neutral', 'act-pill act-pill-icon act-pill-danger', 'class="h-4 w-4"', 'gap-1'] as $needle) {
            $this->assertStringContainsString($needle, $documents, '开单页标杆被改动：' . $needle);
        }

        $withFile = Product::create([
            'name' => '带资料产品', 'code' => 'V52-001', 'series' => 'Series A', 'price' => 1,
        ]);
        $this->attachFile($withFile, '使用说明书.pdf', 'product-files/1/use.pdf', 'manual');
        Product::create([
            'name' => '无资料产品', 'code' => 'V52-002', 'series' => 'Series A', 'price' => 1,
        ]);

        $html = (string) Livewire::test(Products::class)->html();
        $this->assertStringContainsString('带资料产品', $html);
        $this->assertStringContainsString('说明书', $html);
        $this->assertStringContainsString('aria-label="预览 使用说明书.pdf"', $html);
        $this->assertStringNotContainsString('aria-label="下载 使用说明书.pdf"', $html, '产品列表只留预览，不提供下载');
        $this->assertStringNotContainsString('download="使用说明书.pdf"', $html);
        $this->assertStringContainsString('order-4 shrink-0 justify-self-end px-0 py-0', $html);
        $this->assertStringContainsString('hidden md:inline text-slate-400', $html, '无资料产品不占位');

        $this->get(route('products.index'))
            ->assertOk()
            ->assertSeeHtml('md:table-cell')
            ->assertSeeHtml('编辑');
    }

    public function test_日常项目零元可记负数仍拒绝且化学品口径不变(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'rent')
            ->set('exp_product', '零元赠品')
            ->set('exp_amount', '0')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => '零元赠品',
            'total' => '0.00',
            'unit_price' => '0.00',
        ]);
        Livewire::test(Ledger::class)->assertSeeHtml('¥0.00');

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'rent')
            ->set('exp_product', '负数支出')
            ->set('exp_amount', '-1')
            ->call('submitExpense')
            ->assertHasErrors('exp_amount');
        $this->assertDatabaseMissing('purchase_records', ['product_name' => '负数支出']);

        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', '零量化学品')
            ->set('exp_qty', '0')
            ->set('exp_price', '5')
            ->call('submitExpense')
            ->assertHasErrors('exp_qty');
        $this->assertDatabaseMissing('purchase_records', ['product_name' => '零量化学品']);
    }
}
