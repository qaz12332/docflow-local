<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestCase;

/**
 * 回归：Livewire 前端资源与 APP_KEY 解耦，杜绝部署后脚本 404。
 *
 * 根因：Livewire 的端点前缀由 APP_KEY 派生
 *   '/livewire-' . substr(hash('sha256', config('app.key').'livewire-endpoint'), 0, 8)
 * 构建期镜像里没有 APP_KEY，若执行 route:cache 会把「空密钥前缀」冻进路由缓存；
 * 运行期 entrypoint 生成真实 APP_KEY，页面渲染出「真实密钥前缀」，两者对不上 →
 * livewire.min.js 与 /livewire-{hash}/update 全部 404，登录组件无法提交。
 *
 * 修复：① Dockerfile 移除 route:cache；② 改为 livewire:publish --assets 发布静态资源，
 * FrontendAssets 检测到 public/vendor/livewire/manifest.json 后改用静态路径
 * /vendor/livewire/livewire.min.js?id={version}，与密钥彻底解耦。
 */
class DeploymentLivewireAssetTest extends TestCase
{
    use RefreshDatabase;

    private function dockerfile(): string
    {
        $path = base_path('Dockerfile');
        $this->assertFileExists($path, 'Dockerfile 必须存在');

        return (string) file_get_contents($path);
    }

    /**
     * 剔除注释行，只保留真正会被执行的内容。
     *
     * Dockerfile 里保留了大段「【禁止 route:cache】」的解释性注释，
     * 直接全文搜索 route:cache 会误判，必须按可执行内容判断。
     */
    private function dockerfileExecutableLines(string $dockerfile): string
    {
        $lines = preg_split('/\R/', $dockerfile) ?: [];
        $executable = array_filter(
            $lines,
            fn (string $line) => ! str_starts_with(ltrim($line), '#')
        );

        return implode("\n", $executable);
    }

    /**
     * B1 静态防线：Dockerfile 必须发布 Livewire 静态资源，且不得再出现可执行的 route:cache。
     */
    public function test_Dockerfile发布静态资源且不执行route_cache(): void
    {
        $dockerfile = $this->dockerfile();

        $this->assertStringContainsString(
            'livewire:publish --assets',
            $dockerfile,
            'Dockerfile 必须执行 livewire:publish --assets，否则运行期回落到随 APP_KEY 变化的动态前缀'
        );

        $this->assertStringNotContainsString(
            'artisan route:cache',
            $dockerfile,
            'Dockerfile 不得执行 artisan route:cache，构建期空 APP_KEY 会把错误的 Livewire 前缀冻进路由缓存'
        );

        // 更强的守卫：可执行行里连 route:cache 字样都不该出现（注释行已剔除，不会误伤解释性说明）。
        $this->assertStringNotContainsString(
            'route:cache',
            $this->dockerfileExecutableLines($dockerfile),
            'Dockerfile 可执行内容中不得出现 route:cache（注释除外）'
        );
    }

    /**
     * B2 静态资源确已发布：manifest.json 与 min 版脚本必须随仓库提供。
     *
     * FrontendAssets::usePublishedAssetsIfAvailable() 以 manifest.json 是否存在作为开关，
     * 且会直接取 $manifest['/livewire.js'] 作为版本号，缺键会致命错误。
     */
    public function test_Livewire静态资源已发布到public目录(): void
    {
        $manifestPath = public_path('vendor/livewire/manifest.json');

        $this->assertFileExists($manifestPath, 'public/vendor/livewire/manifest.json 必须存在，它是启用静态资源路径的开关');
        $this->assertFileExists(
            public_path('vendor/livewire/livewire.min.js'),
            '生产（APP_DEBUG=false）加载的是 livewire.min.js，该文件必须已发布'
        );

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        $this->assertIsArray($manifest, 'manifest.json 必须是合法 JSON 对象');
        $this->assertArrayHasKey('/livewire.js', $manifest, 'manifest.json 必须含 /livewire.js 键，Livewire 取它作为静态资源版本号');
    }

    /**
     * B3 生产语义：脚本 src 走静态路径，不含随 APP_KEY 变化的动态前缀。
     *
     * 显式把 app.debug 置为 false 以还原生产容器（Dockerfile 里 APP_DEBUG=false）；
     * 本地 .env 是 APP_DEBUG=true，Livewire 会改选未压缩的 livewire.js，
     * 不固定该开关就测不到线上真正加载的文件。
     */
    public function test_生产模式脚本走静态路径而非密钥派生前缀(): void
    {
        config(['app.debug' => false]);

        $src = $this->scriptSrc();

        $this->assertStringContainsString(
            '/vendor/livewire/livewire.min.js',
            $src,
            '生产模式下 Livewire 脚本必须走已发布的静态路径，才能与 APP_KEY 解耦'
        );
        $this->assertStringNotContainsString(
            '/livewire-',
            $src,
            '脚本地址不得包含 /livewire-{hash} 动态前缀，否则密钥一变就 404'
        );
    }

    /**
     * B3 补充：调试模式下同样走静态目录（只是换成未压缩文件），证明解耦与 debug 开关无关。
     */
    public function test_调试模式脚本同样走静态目录(): void
    {
        config(['app.debug' => true]);

        $src = $this->scriptSrc();

        $this->assertStringContainsString('/vendor/livewire/livewire.js', $src, '调试模式应加载已发布的未压缩静态脚本');
        $this->assertStringNotContainsString('/livewire-', $src, '调试模式同样不得回落到密钥派生前缀');
    }

    /**
     * B4 update 端点保持「运行期实时派生」：与当前 APP_KEY 一致。
     *
     * 脚本资源已静态化，但 update 端点仍按密钥派生 —— 这本身没问题，
     * 前提是它在运行期实时计算（而非被 route:cache 冻结成构建期的空密钥前缀）。
     * 本用例守住这一点：渲染出的 data-update-uri 必须等于当前密钥算出的前缀。
     */
    public function test_update端点前缀与当前密钥实时一致(): void
    {
        $html = FrontendAssets::js([]);

        $this->assertMatchesRegularExpression(
            '/data-update-uri="[^"]*'.preg_quote(EndpointResolver::updatePath(), '/').'"/',
            $html,
            'update 端点必须与运行期 APP_KEY 派生的前缀一致，说明未被路由缓存冻结'
        );
    }

    /**
     * 渲染 Livewire 脚本标签并取出 src 属性。
     *
     * 只断言 src：同一个标签里的 data-update-uri 本就带密钥派生前缀，
     * 对整段 HTML 做「不含 /livewire-」断言会误红。
     */
    private function scriptSrc(): string
    {
        $html = FrontendAssets::js([]);

        $this->assertMatchesRegularExpression('/src="[^"]+"/', $html, 'Livewire 脚本标签应包含 src 属性');
        preg_match('/src="([^"]+)"/', $html, $matches);

        return $matches[1];
    }
}
