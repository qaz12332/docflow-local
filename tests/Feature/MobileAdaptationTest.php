<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v3.2.0 手机网页适配回归测试。
 *
 * 断言集中在视图层类名与 CSS 规则：安全区、44px 触控区、16px 输入字号、
 * 桌面表格最小宽度与滚动容器、手机卡片式上下滑、viewport 不禁用缩放。
 * 不触碰任何业务逻辑与数据契约。
 */
class MobileAdaptationTest extends TestCase
{
    use RefreshDatabase;

    /** 读取视图源文件，便于断言测试依赖的 class 确实写在 blade 中。 */
    private function viewSource(string $relativePath): string
    {
        return (string) file_get_contents(resource_path('views/' . $relativePath));
    }

    public function test_布局包含安全区与四十四像素触控区(): void
    {
        $app = $this->viewSource('layouts/app.blade.php');
        $guest = $this->viewSource('layouts/guest.blade.php');

        foreach (['top', 'bottom', 'left', 'right'] as $side) {
            $this->assertStringContainsString('env(safe-area-inset-' . $side . ')', $app);
        }

        $this->assertStringContainsString('env(safe-area-inset-top)', $guest);
        $this->assertStringContainsString('env(safe-area-inset-bottom)', $guest);
        $this->assertStringContainsString('min-h-11 min-w-11', $app);
        $this->assertStringContainsString('md:h-16 md:flex-nowrap', $app);
    }

    public function test_viewport启用安全区且不禁用缩放(): void
    {
        foreach (['layouts/app.blade.php', 'layouts/guest.blade.php'] as $layout) {
            $source = $this->viewSource($layout);
            $this->assertStringContainsString(
                '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">',
                $source
            );
            $this->assertStringNotContainsString('maximum-scale', $source);
            $this->assertStringNotContainsString('user-scalable=no', $source);
        }
    }

    public function test_桌面业务表格都有最小宽度与滚动容器(): void
    {
        $views = glob(resource_path('views/livewire/*.blade.php'));
        $views = array_merge($views, glob(resource_path('views/livewire/*/*.blade.php')));
        $views = array_merge($views, glob(resource_path('views/livewire/*/*/*.blade.php')));

        $tableCount = 0;
        foreach ($views as $path) {
            $source = (string) file_get_contents($path);
            $matches = [];
            preg_match_all('/<table[^>]*>/', $source, $matches);
            foreach ($matches[0] as $tableTag) {
                $tableCount++;
                $this->assertStringContainsString('min-w-', $tableTag, $path . ' 中存在未设最小宽度的表格');
            }
            if (str_contains($source, '<table')) {
                $this->assertStringContainsString('overflow-x-auto', $source, $path . ' 的表格缺少横向滚动容器');
            }
        }

        $this->assertGreaterThanOrEqual(19, $tableCount, '应覆盖全部业务表格页面');
    }

    public function test_全局样式保证十六像素输入与触控间距(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('font-size: 16px', $css);
        $this->assertStringContainsString('min-height: 44px', $css);
        $this->assertStringContainsString('@apply w-full min-h-11', $css);
        $this->assertStringContainsString('text-base', $css);
        $this->assertStringContainsString('-webkit-overflow-scrolling: touch', $css);
    }

    public function test_高频页面渲染包含手机适配类(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('min-h-11', false)
            ->assertSee('v' . config('version.app'));

        $cases = [
            'products.index' => 'md:min-w-[1080px]',
            'customers.index' => 'md:min-w-[720px]',
            'ledger.index' => 'md:min-w-[720px]',
            'documents.index' => 'md:min-w-[720px]',
        ];
        foreach ($cases as $routeName => $desktopWidth) {
            $html = $this->get(route($routeName))
                ->assertOk()
                ->assertSee('overflow-x-auto', false)
                ->assertSee('block w-full min-w-0 text-left text-sm md:table', false)
                ->assertSee($desktopWidth, false)
                ->getContent();

            // v5.1.0 R3：手机视图不得出现无 md: 前缀的强制最小宽度（会横向滚动）。
            $this->assertDoesNotMatchRegularExpression(
                '/(?<!md:)min-w-\[\d+px\]/',
                (string) $html,
                $routeName . ' 仍有无条件 min-w-[...px] 横滑表格'
            );
        }

        $this->get(route('products.index'))->assertOk()->assertSee('min-h-11', false);
        $this->get(route('ledger.index'))->assertOk()->assertSee('min-h-11', false);
    }

    public function test_登录页输入框使用十六像素与大触控区(): void
    {
        $login = $this->viewSource('livewire/auth/login.blade.php');
        $password = $this->viewSource('livewire/auth/password-change.blade.php');

        foreach ([$login, $password] as $source) {
            $this->assertStringContainsString('field-input text-base min-h-11', $source);
            $this->assertStringContainsString('w-full min-h-11', $source);
        }

        $this->assertStringContainsString('p-6 shadow-xl sm:p-8', $login);
    }

    /**
     * 防回归：Tailwind utilities 层高于 base/components，控件上的 text-sm(14px) 会
     * 覆盖全局 16px 规则，导致 iPhone Safari 聚焦时整页放大。
     * 逐个扫描真实 class token，file:text-sm 这类伪元素类不受影响。
     */
    public function test_所有表单控件不得使用小于十六像素的文本类(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)
        );

        $offenders = [];
        foreach ($iterator as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            preg_match_all('/<(input|select|textarea)\b[^>]*>/is', $source, $matches);
            foreach ($matches[0] as $tag) {
                if (!preg_match('/\bclass\s*=\s*"([^"]*)"/is', $tag, $classMatch)) {
                    continue;
                }
                $tokens = preg_split('/\s+/', trim($classMatch[1])) ?: [];
                foreach (['text-xs', 'text-sm'] as $forbidden) {
                    if (in_array($forbidden, $tokens, true)) {
                        $offenders[] = str_replace(resource_path('views') . '/', '', $file->getPathname())
                            . ' -> ' . preg_replace('/\s+/', ' ', $tag);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, '表单控件禁止出现 text-xs / text-sm（必须 ≥16px）');
    }
}
