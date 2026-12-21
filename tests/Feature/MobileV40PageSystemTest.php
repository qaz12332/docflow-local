<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * v4.0.0 手机专属页面体系回归测试。
 *
 * 只断言视图结构、样式规则与路由可达性；不触碰任何 Livewire 业务方法、
 * 模型、数据库或电脑端行为契约。
 */
class MobileV40PageSystemTest extends TestCase
{
    use RefreshDatabase;

    /** 读取视图源文件。 */
    private function viewSource(string $relativePath): string
    {
        return (string) file_get_contents(resource_path('views/' . $relativePath));
    }

    /** 读取 CSS 源文件。 */
    private function cssSource(): string
    {
        return (string) file_get_contents(resource_path('css/app.css'));
    }

    public function test_手机专属路由均可访问且使用无侧边栏的手机布局(): void
    {
        $cases = [
            'mobile.home' => ['记一笔支出', '新建单据', '查产品', '查客户', '今日待办'],
            'mobile.ledger' => ['section-expense', 'mobile-page'],
            'mobile.documents' => ['/m/documents/create/quotation', 'mobile-documents'],
            'mobile.products' => ['block w-full min-w-0 text-left text-sm md:table', 'md:min-w-[1080px]'],
            'mobile.customers' => ['block w-full min-w-0 text-left text-sm md:table', 'md:min-w-[720px]'],
        ];

        foreach ($cases as $routeName => $needles) {
            $response = $this->get(route($routeName));
            $response->assertOk();
            $html = $response->getContent();

            $this->assertStringContainsString('mobile-shell', $html, $routeName . ' 未使用手机布局');
            $this->assertStringContainsString('mobile-tabbar', $html, $routeName . ' 缺少底部 Tab');
            $this->assertStringNotContainsString('sidebarOpen', $html, $routeName . ' 不应出现电脑端侧边栏');

            foreach ($needles as $needle) {
                $response->assertSee($needle, false);
            }
        }
    }

    public function test_手机开单页复用现有组件且停用类型不可达(): void
    {
        // v5.11.0：手机端新建入口同样直接生成空白草稿并 302 到手机编辑页（跟随后 200）
        $this->followingRedirects()
            ->get(route('mobile.documents.create', 'quotation'))
            ->assertOk()
            ->assertSee('mobile-document-form', false)
            ->assertSee('wire:snapshot', false);

        $this->get('/m/documents/create/unknown')->assertNotFound();
    }

    public function test_手机布局结构包含五Tab安全区与触控字号(): void
    {
        $layout = $this->viewSource('layouts/mobile.blade.php');

        // 无侧边栏（桌面 app 布局的标志性结构与 Alpine 状态都不存在）
        $this->assertStringNotContainsString('<aside', $layout);
        $this->assertStringNotContainsString('sidebarOpen', $layout);

        // iPhone 安全区：viewport-fit=cover + 四边 env()
        $this->assertStringContainsString(
            '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">',
            $layout
        );
        foreach (['top', 'bottom', 'left', 'right'] as $side) {
            $this->assertStringContainsString('env(safe-area-inset-' . $side . ')', $layout);
        }

        // v5.1.1 R2：5 个底部 Tab：首页 / 记账 / 开单 / 产品 / 客户
        $this->assertSame(5, substr_count($layout, 'class="mobile-tab '));
        foreach (['mobile.home', 'mobile.ledger', 'mobile.documents', 'mobile.products', 'mobile.customers'] as $routeName) {
            $this->assertStringContainsString('route(\'' . $routeName . '\')', $layout);
        }
        foreach (['>首页<', '>记账<', '>开单<', '>产品<', '>客户<'] as $label) {
            $this->assertStringContainsString($label, $layout);
        }
        $this->assertStringContainsString("request()->routeIs('mobile.home')", $layout);

        // 44px 触控 / 16px 字号 / 固定底栏层级
        $this->assertStringContainsString('min-h-11', $layout);
        $this->assertStringContainsString('text-base', $layout);
        $this->assertStringContainsString('grid-cols-5', $layout);
        $this->assertStringContainsString('fixed inset-x-0 bottom-0 z-50', $layout);
        $this->assertStringNotContainsString('user-scalable=no', $layout);
    }

    public function test_电脑端路由与侧边栏布局保持原样(): void
    {
        foreach (['dashboard', 'ledger.index', 'documents.index', 'products.index', 'customers.index'] as $routeName) {
            $this->assertTrue(Route::has($routeName), $routeName . ' 路由丢失');
            $html = $this->get(route($routeName))->assertOk()->getContent();
            $this->assertStringContainsString('sidebarOpen', $html, $routeName . ' 应仍使用电脑端布局');
            $this->assertStringContainsString('md:static md:translate-x-0', $html);
            $this->assertStringNotContainsString('mobile-tabbar', $html);
        }

        foreach (['documents.create', 'documents.edit', 'documents.print', 'orders.index', 'reports.financial'] as $routeName) {
            $this->assertTrue(Route::has($routeName), $routeName . ' 电脑端路由丢失');
        }
    }

    public function test_手机自动跳转脚本只跳首页且有电脑版出口(): void
    {
        $app = $this->viewSource('layouts/app.blade.php');

        foreach ([
            'window.innerWidth <= 768',
            "location.pathname === '/'",
            "location.replace('/m')",
            'sessionStorage',
            'desktop=1',
        ] as $needle) {
            $this->assertStringContainsString($needle, $app, '跳转 JS 缺少：' . $needle);
        }

        // 只改电脑首页输出：脚本随布局出现；手机布局不重复注入跳转
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee("location.replace('/m')", false);
        $this->assertStringNotContainsString("location.replace('/m')", $this->viewSource('layouts/mobile.blade.php'));

        // 出口链接带 desktop=1，且手机首页可见
        $this->get(route('mobile.home'))->assertOk()->assertSee('?desktop=1', false);
    }

    public function test_打印工具栏手机按钮样式与打印隔离(): void
    {
        $toolbar = $this->viewSource('print/_toolbar.blade.php');
        $styles = $this->viewSource('print/_styles.blade.php');

        $this->assertStringContainsString('🖨 打印 / 保存为 PDF', $toolbar);
        $this->assertStringContainsString('class="tb-btn tb-primary"', $toolbar);
        $this->assertStringContainsString('print-toolbar-actions flex flex-wrap', $toolbar);

        foreach ([
            '@media screen and (max-width: 767px)',
            'min-height: 44px',
            'font-size: 16px',
            'flex-wrap: wrap',
            'env(safe-area-inset-bottom)',
            'viewport-fit=cover',
            '@media print',
            '.print-toolbar { display: none !important; }',
        ] as $needle) {
            $this->assertStringContainsString($needle, $styles, '打印样式缺少：' . $needle);
        }
    }

    public function test_日期与月份输入手机不挤压错行(): void
    {
        $css = $this->cssSource();
        foreach ([
            "input[type='date']",
            "input[type='month']",
            'width: 100%',
            'max-width: 100%',
            'min-width: 0',
            'min-height: 44px',
            'font-size: 16px',
            '.mobile-shell .mobile-action-bar',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css, '日期样式缺少：' . $needle);
        }

        // 12 个含日期输入的页面：窄容器必须能换行/单列，避免错行
        $containers = [
            'livewire/activity-logs/index.blade.php' => 'flex flex-wrap items-center gap-3',
            'livewire/financial-report.blade.php' => 'flex flex-wrap items-end gap-4',
            'livewire/ledger/index.blade.php' => 'flex flex-wrap',
            'livewire/orders/index.blade.php' => 'flex flex-wrap items-center gap-2',
            'livewire/orders/form.blade.php' => 'grid grid-cols-1',
            'livewire/documents/forms/contract.blade.php' => 'grid-cols-1',
            'livewire/documents/forms/delivery.blade.php' => 'grid-cols-1',
            'livewire/documents/forms/manual.blade.php' => 'grid-cols-1',
            'livewire/documents/forms/msds.blade.php' => 'grid-cols-1',
            'livewire/documents/forms/purchase.blade.php' => 'grid-cols-1',
            'livewire/documents/forms/quotation.blade.php' => 'grid-cols-1',
            'livewire/documents/forms/statement.blade.php' => 'grid-cols-1',
        ];
        foreach ($containers as $view => $containerClass) {
            $source = $this->viewSource($view);
            $this->assertMatchesRegularExpression('/type="(date|month)"/', $source, $view);
            $this->assertStringContainsString($containerClass, $source, $view . ' 日期容器未做窄屏适配');
        }
    }

    public function test_版本号已升级且手机首页可见(): void
    {
        $this->assertSame('5.12.0', config('version.app'));
        $this->get(route('mobile.home'))->assertOk()->assertSee('v5.12.0');
    }
}
