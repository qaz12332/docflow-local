<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\EmailDocument;
use App\Models\CompanySetting;
use App\Models\Document;
use App\Services\BackupService;
use App\Support\BackupManifest;
use App\Support\CompanyBrand;
use Database\Seeders\CompanySettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.0.0 白牌化 / 多公司化回归。
 *
 * 覆盖：中性默认值、客户原文回归、首次引导弹窗、文案读客户设置、
 * seeder 不覆盖现场数据、旧备份前缀兼容、仓库文档无品牌残留。
 */
class WhiteLabelTest extends TestCase
{
    use RefreshDatabase;

    private const FALLBACK = '请到系统设置填写公司名称';

    private const PROMPT_MARKER = 'data-test="company-setup-prompt"';

    /** 历史品牌字样（用 Unicode 转义书写，避免仓库源码出现该字面量）。 */
    private const LEGACY_BRAND = "\u{4F18}\u{9540}";

    public function test_未填公司名时首页显示中性提示并弹出首次引导(): void
    {
        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('欢迎使用 ' . self::FALLBACK, $html);
        $this->assertStringContainsString(self::PROMPT_MARKER, $html);
        $this->assertStringContainsString('完善公司信息', $html);
        $this->assertStringContainsString(route('settings.index'), $html);
    }

    public function test_已填公司名时显示客户原名且不出现首次引导(): void
    {
        $this->company(['company_name' => '星辰实业有限公司', 'logo_path' => 'brand/client-logo.png']);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('欢迎使用 星辰实业有限公司', $html);
        $this->assertStringNotContainsString(self::FALLBACK, $html);
        $this->assertStringNotContainsString(self::PROMPT_MARKER, $html);
        $this->assertStringContainsString(asset('storage/brand/client-logo.png'), $html);
    }

    public function test_手机首页在无公司名时同样出现引导(): void
    {
        $html = $this->get(route('mobile.home'))->assertOk()->getContent();

        $this->assertStringContainsString(self::PROMPT_MARKER, $html);
        $this->assertStringContainsString('文档管理系统 · 手机版', $html);
    }

    public function test_登录页使用中性系统名(): void
    {
        \Illuminate\Support\Facades\Auth::logout();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(CompanyBrand::appName())
            ->assertDontSee(self::LEGACY_BRAND);
    }

    public function test_技术支持语读取客户公司名且无客户名时用中性文案(): void
    {
        $this->company(['company_name' => '海岳表面科技有限公司']);

        $component = Livewire::test(DocumentForm::class, ['type' => 'manual']);
        $this->assertStringContainsString('海岳表面科技有限公司', (string) $component->get('data')['tech_support']);
        $this->assertStringNotContainsString(self::LEGACY_BRAND, (string) $component->get('data')['tech_support']);

        DB::table('company_settings')->update(['company_name' => '']);
        $component = Livewire::test(DocumentForm::class, ['type' => 'manual']);
        $this->assertStringContainsString('本公司技术工程师', (string) $component->get('data')['tech_support']);
    }

    public function test_邮件主题与落款读取客户公司名(): void
    {
        $this->company(['company_name' => '远山制造有限公司']);
        $document = Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-2026-001',
            'title' => '报价单',
            'status' => 'draft',
        ]);

        $component = Livewire::test(EmailDocument::class, ['document' => $document]);
        $this->assertStringContainsString('【远山制造有限公司】', (string) $component->get('subject'));
        $body = (string) $component->get('body');
        // v5.7.0：落款规范为「此致 / 敬礼！/ 公司名 / 联系方式 / 日期」
        $this->assertStringContainsString("此致\n敬礼！\n\n远山制造有限公司", $body);
        $this->assertStringEndsWith(now()->format('Y-m-d'), $body);
        $this->assertStringNotContainsString(self::LEGACY_BRAND, $body);
    }

    public function test_无公司名时邮件落款用中性系统名(): void
    {
        $document = Document::create([
            'type' => 'quotation',
            'doc_no' => 'Q-2026-002',
            'title' => '报价单',
            'status' => 'draft',
        ]);

        $component = Livewire::test(EmailDocument::class, ['document' => $document]);
        $this->assertStringContainsString('【' . CompanyBrand::appName() . '】', (string) $component->get('subject'));
        $body = (string) $component->get('body');
        $this->assertStringContainsString("此致\n敬礼！\n\n" . CompanyBrand::appName(), $body);
        $this->assertStringEndsWith(now()->format('Y-m-d'), $body);
    }

    public function test_seeder不写入具体客户资料且重跑不覆盖现场数据(): void
    {
        $this->company(['company_name' => '现场客户有限公司', 'tax_number' => 'SITE-TAX-001']);

        Artisan::call('db:seed', ['--class' => CompanySettingSeeder::class, '--force' => true]);

        $setting = CompanySetting::current();
        $this->assertNotNull($setting);
        $this->assertSame('现场客户有限公司', $setting->company_name);
        $this->assertSame('SITE-TAX-001', $setting->tax_number);
    }

    public function test_空库执行seeder后公司名为空以触发首次引导(): void
    {
        Artisan::call('db:seed', ['--class' => CompanySettingSeeder::class, '--force' => true]);

        $setting = CompanySetting::current();
        $this->assertNotNull($setting);
        $this->assertSame('', (string) $setting->company_name);
        $this->assertFalse(CompanyBrand::hasCompanyName($setting));
    }

    public function test_seeder在没有id_1行但已有其它行时仍创建id为1的设置(): void
    {
        DB::table('company_settings')->insert([
            'id' => 7,
            'company_name' => '历史行',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Artisan::call('db:seed', ['--class' => CompanySettingSeeder::class, '--force' => true]);

        $this->assertNotNull(CompanySetting::find(1));
        $this->assertSame('', (string) CompanySetting::find(1)?->company_name);
        $this->assertSame('历史行', (string) DB::table('company_settings')->where('id', 7)->value('company_name'));
    }

    public function test_旧备份清单的generator仍可读取还原(): void
    {
        $stage = sys_get_temp_dir() . '/docflow_legacy_manifest_' . bin2hex(random_bytes(4));
        mkdir($stage, 0755, true);

        try {
            $manifest = BackupManifest::build($stage, ['app_env' => 'testing']);
            // 模拟历史备份包：generator 为旧版标识，schema_version 不变。
            $manifest['generator'] = 'uplating-backup/1.0';
            BackupManifest::write($stage, $manifest);

            $read = BackupManifest::read($stage);
            $this->assertSame('uplating-backup/1.0', $read['generator']);
            $this->assertTrue(BackupManifest::verify($stage, $read));
        } finally {
            @unlink($stage . '/manifest.json');
            @rmdir($stage);
        }
    }

    public function test_候选前缀工具返回当前与历史且现场配置优先(): void
    {
        $service = app(BackupService::class);

        config(['backup.path_prefix' => 'docflow']);
        $this->assertSame(['docflow', BackupService::LEGACY_PATH_PREFIX], $service->remoteReadPrefixes());

        // 现场 .env 仍用旧前缀时，只有该前缀，不改变既有行为。
        config(['backup.path_prefix' => BackupService::LEGACY_PATH_PREFIX]);
        $this->assertSame([BackupService::LEGACY_PATH_PREFIX], $service->remoteReadPrefixes());
    }

    /**
     * 全仓品牌残留扫描（排除 vendor / node_modules / .git / 构建产物 / 本地 .env）。
     *
     * 允许保留的「遗留部署标识」白名单：
     * - compose 文件与部署文档里的容器名（uplating-app 等），改动会破坏现场部署；
     * - BackupService::LEGACY_PATH_PREFIX 兼容常量；
     * - 备份测试中模拟现场 env 与旧备份包的夹具。
     * 除这些明确允许的行之外，仓库任何文件不得出现品牌字样。
     */
    public function test_全仓文件无未授权品牌残留(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if (! $item->isFile() || ! $item->isReadable()) {
                continue;
            }
            $path = $item->getPathname();
            $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
            if ($this->isExcludedFromBrandScan($relative)) {
                continue;
            }
            $files[$relative] = $path;
        }

        // 防「假绿」：关键文件必须在扫描集合内。
        foreach ([
            'README.md', '.env.example', 'deploy/.env.example', 'docker-compose.yml',
            'docker-compose.pull.yml', 'deploy/docker-compose.nas.yml',
            'docs/system_design.md', 'docs/排障手册.md', 'docs/sequence-diagram.mermaid',
            'start.command', '本地测试-启动.command', 'package-lock.json',
            'app/Services/BackupService.php', '系统架构与实施规划.md',
        ] as $required) {
            $this->assertArrayHasKey($required, $files, '品牌扫描必须覆盖：' . $required);
        }
        $this->assertGreaterThan(60, count($files), '品牌扫描覆盖文件数异常偏少');

        foreach ($files as $relative => $path) {
            foreach (explode("\n", (string) file_get_contents($path)) as $index => $line) {
                if (! preg_match('/' . self::LEGACY_BRAND . '|[Uu][-_]?plating/i', $line)) {
                    continue;
                }
                $this->assertTrue(
                    $this->isAllowedLegacyBrandLine((string) $relative, $line),
                    sprintf('未授权品牌残留：%s:%d → %s', $relative, $index + 1, trim($line))
                );
            }
        }
    }

    /** 扫描排除项：依赖、构建产物、运行时数据与本地未跟踪配置。 */
    private function isExcludedFromBrandScan(string $relative): bool
    {
        foreach (['vendor/', 'node_modules/', '.git/', 'storage/', 'public/build/', 'public/storage/', 'bootstrap/cache/'] as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }

        return $relative === '.env'
            || str_starts_with($relative, '.env.local')
            || str_ends_with($relative, '.log')
            || str_ends_with($relative, '.sqlite');
    }

    /** 遗留部署标识 / 兼容夹具白名单（仅按行放行）。 */
    private function isAllowedLegacyBrandLine(string $relative, string $line): bool
    {
        if (str_contains($line, 'LEGACY_PATH_PREFIX')) {
            return true;
        }
        if (preg_match('/u-?plating-(?:app|scheduler|docflow)/i', $line)) {
            return true;
        }

        return str_starts_with($relative, 'tests/') && stripos($line, 'uplating') !== false;
    }

    /**
     * 建一条 id=1 的公司设置（CompanySetting::current() 约定）。
     */
    private function company(array $attributes = []): void
    {
        DB::table('company_settings')->insert(array_merge([
            'id' => 1,
            'company_name' => '默认客户有限公司',
            'logo_path' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }
}
