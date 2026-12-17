<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\SalesRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v3.1.0：首页修正——品牌横幅 + Logo、库存预警回归、经营分析默认收起。
 *
 * 只验证展示层：Dashboard 的业务计算、应收 Listing 与库存/财务记账口径保持 v3.0.0 原样。
 */
class DashboardV31HomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_欢迎横幅含渐变品牌色公司名日期与版本(): void
    {
        $this->company(['company_name' => '示例表面处理有限公司']);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        foreach ([
            'id="welcome-banner"', 'bg-gradient-to-br', 'from-brand-600', 'via-brand-700', 'to-brand-900',
            '欢迎使用 示例表面处理有限公司', now()->format('Y-m-d'), 'v' . config('version.app'),
        ] as $needle) {
            $this->assertStringContainsString($needle, $html, "横幅应包含：{$needle}");
        }
    }

    public function test_公司配置了logo时横幅渲染storage图片(): void
    {
        $this->company([
            'company_name' => '示例表面处理有限公司',
            'logo_path' => 'brand/dashboard-logo.png',
        ]);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('alt="Logo"', $html);
        $this->assertStringContainsString(asset('storage/brand/dashboard-logo.png'), $html);
    }

    public function test_公司没有logo时首页不报错也不渲染logo标签(): void
    {
        $this->company(['company_name' => '无图公司']);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('欢迎使用 无图公司', $html);
        $bannerStart = strpos($html, 'id="welcome-banner"');
        $bannerEnd = strpos($html, 'id="today-todo"');
        $this->assertNotFalse($bannerStart);
        $this->assertNotFalse($bannerEnd);
        $banner = substr($html, $bannerStart, $bannerEnd - $bannerStart);
        $this->assertStringNotContainsString('<img', $banner, '横幅不应渲染空 Logo');
        $this->assertStringNotContainsString('alt="Logo"', $html);
    }

    public function test_库存预警回到首页并正确标出缺货与偏低(): void
    {
        Inventory::create(['product_name' => '缺货原料', 'qty' => 0, 'unit' => 'kg']);
        Inventory::create(['product_name' => '偏低原料', 'qty' => 3, 'unit' => 'kg']);
        Inventory::create(['product_name' => '充足原料', 'qty' => 50, 'unit' => 'kg']);

        $analytics = Livewire::test(Dashboard::class)->get('analytics');
        $this->assertSame('缺货原料', $analytics['inventory']->first()['name'], '库存数据计算口径不得改动');
        $this->assertSame('out', $analytics['inventory']->first()['level']);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('id="stock-warning"', $html);
        $this->assertStringContainsString('库存预警', $html);
        $this->assertStringContainsString('缺货原料', $html);
        $this->assertStringContainsString('偏低原料', $html);
        $this->assertStringContainsString('3.0 kg', $html);
        $this->assertStringContainsString('缺货', $html);
        $this->assertStringContainsString('偏低', $html);
        $this->assertStringNotContainsString('充足原料', $html, '库存充足项不应挤占预警位');
    }

    public function test_无预警库存时显示库存充足(): void
    {
        Inventory::create(['product_name' => '充足原料', 'qty' => 99, 'unit' => 'kg']);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('id="stock-warning"', $html);
        $this->assertStringContainsString('库存充足，暂无缺货或偏低项目。', $html);
    }

    public function test_经营分析折叠区默认收起且包含趋势与top5内容(): void
    {
        $customer = Customer::create(['name' => '趋势大客户']);
        SalesRecord::create([
            'record_date' => now()->format('Y-m-d'),
            'customer_id' => $customer->id,
            'amount' => '12345.00',
        ]);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<details[^>]*id="business-analysis"[^>]*>/', $html, $matches));
        $this->assertStringNotContainsString(' open', $matches[0], '经营分析默认收起');
        $this->assertStringContainsString('经营分析（趋势 · Top5）', $html);
        $this->assertStringContainsString('近 6 月经营趋势', $html);
        $this->assertStringContainsString('aria-label="经营趋势图"', $html);
        $this->assertStringContainsString('客户贡献度 · Top 5', $html);
        $this->assertStringContainsString('产品收入 · Top 5', $html);
        $this->assertStringContainsString('趋势大客户', $html, 'Top5 数据应在折叠区内渲染');
        $this->assertStringContainsString('12,345', $html);
    }

    public function test_无公司设置与无业务数据时首页仍可打开(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('欢迎使用 请到系统设置填写公司名称', $html);
        $this->assertStringContainsString('今天没有需要催款的客户', $html);
        $this->assertStringContainsString('库存充足，暂无缺货或偏低项目。', $html);
        $this->assertStringContainsString('暂无销售收入数据（结款后自动统计）', $html);
        $this->assertStringContainsString('暂无带产品的已结款订单', $html);
    }

    /**
     * 建一条 id=1 的公司设置（CompanySetting::current() 约定）。
     */
    private function company(array $attributes = []): void
    {
        DB::table('company_settings')->insert(array_merge([
            'id' => 1,
            'company_name' => '示例表面处理有限公司',
            'logo_path' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }
}
