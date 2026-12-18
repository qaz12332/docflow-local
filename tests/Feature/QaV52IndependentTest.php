<?php

namespace Tests\Feature;

use App\Livewire\Ledger;
use App\Livewire\Mobile\Home;
use App\Livewire\Products;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\PurchaseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QA 独立回归（严过关）v5.2.0。
 *
 * 刻意不复用 MobileV52UiTest 的断言路径：
 * - H1 用 Livewire::test 实测桌面组件（而非 app()+mount 手工实例化）；
 * - H3 用真实落库 + 渲染双断言，补齐工程师未覆盖的「化学品 qty×price」口径；
 * - 另补折叠边界、空库存、提交后状态等探查。
 */
class QaV52IndependentTest extends TestCase
{
    use RefreshDatabase;

    /** 造一份挂到产品上的资料，用于就地下载渲染断言。 */
    private function attachFile(Product $product, string $name): void
    {
        $file = ProductFile::create([
            'file_name' => $name,
            'file_path' => 'product-files/qa/' . $name,
            'file_type' => 'manual',
            'file_size' => 102400,
        ]);
        $product->files()->attach($file->id);
    }

    // ==================== H1：桌面零影响 ====================

    public function test_h1_桌面Livewire组件默认全展开且表单与进出存真实渲染(): void
    {
        // Arrange：TestCase 默认请求为普通路由，并非 mobile.ledger。
        // Act：直接通过 Livewire::test 实例化桌面 Ledger 组件。
        $ledger = Livewire::test(Ledger::class);

        // Assert：折叠开关默认 true，且表单/进出存 DOM 确实存在。
        $ledger->assertSet('expenseFormOpen', true)
            ->assertSet('stockSectionOpen', true)
            ->assertSeeHtml('wire:model.live="exp_amount"')
            ->assertSeeHtml('wire:model.live="stockFrom"')
            ->assertSeeHtml('wire:model.live="stockTo"')
            ->assertSeeHtml('border-2 border-brand-200')
            ->assertSeeHtml('md:px-5 md:py-4');
    }

    public function test_h1_桌面四页HTTP200且关键内容存在(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('今日待办')
            ->assertSee('常用入口');

        $this->get(route('ledger.index'))
            ->assertOk()
            ->assertSeeHtml('wire:model.live="exp_amount"')
            ->assertSeeHtml('id="section-stock"')
            ->assertSeeHtml('wire:model.live="stockFrom"');

        Product::create(['name' => 'QA桌面对照产品', 'code' => 'QA-DESK', 'price' => 1]);
        $this->get(route('products.index'))
            ->assertOk()
            ->assertSeeHtml('md:table-cell')
            ->assertSee('QA桌面对照产品')
            ->assertSee('编辑');

        $this->get(route('documents.index'))
            ->assertOk()
            ->assertSee('文件生成');
    }

    // ==================== H2：开单页标杆未被 v5.2 改动 ====================

    public function test_h2_开单页order4三图标结构完整且产品页无编辑删除wire(): void
    {
        $documents = (string) file_get_contents(resource_path('views/livewire/documents/index.blade.php'));
        foreach ([
            'order-3 shrink-0',
            'act-pill act-pill-icon act-pill-brand',
            'act-pill act-pill-icon act-pill-neutral',
            'act-pill act-pill-icon act-pill-danger',
            'aria-label="打印单据"',
            'aria-label="编辑单据"',
            'aria-label="删除单据"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $documents, '开单页标杆结构缺失：' . $needle);
        }

        // 产品页列表不得新增编辑/删除 wire 动作（编辑删除只在详情页）。
        $products = (string) file_get_contents(resource_path('views/livewire/products/index.blade.php'));
        $this->assertStringNotContainsString('wire:click="edit(', $products);
        $this->assertStringNotContainsString('wire:click="download', $products);
        $this->assertStringContainsString('hidden md:table-cell', $products, '手机端操作列应隐藏');
    }

    // ==================== H3：金额口径不串味 ====================

    public function test_h3_日常项目零元保存成功且列表显示零(): void
    {
        $ledger = Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'rent')
            ->set('exp_product', 'QA独立零元赠品')
            ->set('exp_amount', '0')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_records', [
            'product_name' => 'QA独立零元赠品',
            'total' => '0.00',
            'unit_price' => '0.00',
        ]);
        $ledger->assertSee('QA独立零元赠品')->assertSee('¥0.00');
    }

    public function test_h3_日常项目负数被拒绝且不落库(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'rent')
            ->set('exp_product', 'QA独立负数支出')
            ->set('exp_amount', '-0.01')
            ->call('submitExpense')
            ->assertHasErrors('exp_amount');

        $this->assertDatabaseMissing('purchase_records', ['product_name' => 'QA独立负数支出']);
    }

    public function test_h3_化学品数量零仍被拒绝(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', 'QA独立零量化学品')
            ->set('exp_qty', '0')
            ->set('exp_price', '5')
            ->call('submitExpense')
            ->assertHasErrors('exp_qty');

        $this->assertDatabaseMissing('purchase_records', ['product_name' => 'QA独立零量化学品']);
    }

    public function test_h3_化学品金额等于数量乘单价且库存同步入库(): void
    {
        Livewire::test(Ledger::class)
            ->call('selectQuickItem', 'chemical')
            ->set('exp_product', 'QA独立化学品计价')
            ->set('exp_qty', '2.5')
            ->set('exp_price', '8')
            ->call('submitExpense')
            ->assertHasNoErrors();

        $record = PurchaseRecord::where('product_name', 'QA独立化学品计价')->first();
        $this->assertNotNull($record, '化学品采购应落库');
        $this->assertEquals(2.5, (float) $record->qty);
        $this->assertEquals(8.0, (float) $record->unit_price);
        $this->assertEquals(20.0, (float) $record->total, '金额必须等于 数量×单价');

        $inv = Inventory::where('product_name', 'QA独立化学品计价')->first();
        $this->assertNotNull($inv, '化学品采购应联动入库');
        $this->assertEquals(2.5, (float) $inv->qty);
    }

    // ==================== 边界探查 ====================

    public function test_边界_库存为空时速览卡显示零数字和空态文案不报错(): void
    {
        $home = Livewire::test(Home::class)->assertSet('stockCardOpen', false);
        $html = (string) $home->html();
        $this->assertMatchesRegularExpression('/缺货\s*<span[^>]*>0<\/span>/', $html);
        $this->assertMatchesRegularExpression('/低库存\s*<span[^>]*>0<\/span>/', $html);

        $home->call('toggleStockCard')
            ->assertSet('stockCardOpen', true)
            ->assertSee('库存充足，暂无缺货或偏低项目。');
    }

    public function test_边界_折叠开关连续点两次回到收起态(): void
    {
        Inventory::create(['product_name' => 'QA缺货品', 'qty' => 0, 'unit' => 'kg']);
        $home = Livewire::test(Home::class)->assertSet('stockCardOpen', false);
        $home->call('toggleStockCard')
            ->assertSet('stockCardOpen', true)
            ->assertSee('查看全部 →');
        $home->call('toggleStockCard')
            ->assertSet('stockCardOpen', false)
            ->assertDontSeeHtml('查看全部 →');
    }

    public function test_边界_手机路由快捷项切换会展开表单并预填(): void
    {
        // 真实 HTTP 请求验证 mount() 手机路由门控：首屏收起、快捷项可见、表单不在 DOM。
        $this->get(route('mobile.ledger'))
            ->assertOk()
            ->assertSeeHtml('id="section-quick-items"')
            ->assertSeeHtml('当前剩余')
            ->assertDontSeeHtml('wire:model.live="exp_amount"');

        // 组件层显式设为收起态后，验证快捷项触发展开的行为本身。
        $ledger = Livewire::test(Ledger::class)
            ->set('expenseFormOpen', false)
            ->set('stockSectionOpen', false)
            ->assertDontSeeHtml('wire:model.live="exp_amount"');

        $ledger->call('selectQuickItem', 'chemical')
            ->assertSet('expenseFormOpen', true)
            ->assertSet('exp_category', PurchaseRecord::CATEGORY_RAW_MATERIAL)
            ->assertSet('stockSectionOpen', false)
            ->assertSeeHtml('wire:model.live="exp_amount"');

        $this->assertSame('公斤', $ledger->get('exp_unit'), '化学品快捷项应预填单位建议');
        $this->assertSame('', $ledger->get('exp_product'), '化学品品名按设计留空待手填');
    }

    public function test_边界_手机提交后表单保持展开便于连记(): void
    {
        Livewire::test(Ledger::class)
            ->set('expenseFormOpen', false)
            ->call('selectQuickItem', 'rent')
            ->set('exp_product', 'QA独立提交后状态')
            ->set('exp_amount', '3')
            ->call('submitExpense')
            ->assertHasNoErrors()
            ->assertSet('expenseFormOpen', true);
    }

    public function test_边界_产品页有资料行渲染下载链接无资料行不留空(): void
    {
        $with = Product::create(['name' => 'QA有资料产品', 'code' => 'QA-001', 'price' => 1]);
        $this->attachFile($with, 'QA说明书.pdf');
        Product::create(['name' => 'QA无资料产品', 'code' => 'QA-002', 'price' => 1]);

        $html = (string) Livewire::test(Products::class)->html();
        $this->assertStringContainsString('aria-label="预览 QA说明书.pdf"', $html);
        $this->assertStringNotContainsString('aria-label="下载 QA说明书.pdf"', $html, '产品列表只留查看，不再有下载');
        $this->assertStringContainsString('order-4 shrink-0 justify-self-end px-0 py-0', $html);
        $this->assertStringContainsString('hidden md:inline text-slate-400', $html, '无资料行手机端不占位');
    }
}
