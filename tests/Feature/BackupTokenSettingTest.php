<?php

namespace Tests\Feature;

use App\Livewire\Backups;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 云端备份令牌在线配置（无需改代码 / 改 .env / 重新部署）。
 *
 * 令牌必须加密落在挂载卷内（storage/app/backup-github-token.enc），
 * 页面只显示尾号，BackupService 优先读在线令牌、回退环境变量。
 * 这里的假令牌仅用于断言，不含任何真实凭据。
 */
class BackupTokenSettingTest extends TestCase
{
    use RefreshDatabase;

    private string $tmpDir = '';
    private string $tokenFile = '';

    /** 环境变量里的旧令牌（仅用于验证回退路径）。 */
    private string $envToken = 'github_pat_11ENVIRONMENT0000000000000000000000000ENV';

    /** 在线配置的新令牌（模拟过期后更换）。 */
    private string $onlineToken = 'github_pat_11ONLINE00000000000000000000000000000XYZ';

    protected function setUp(): void
    {
        parent::setUp();

        // 令牌配置已迁入备份管理页，Backups::mount 有 is_admin 门禁，需显式管理员身份
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->tmpDir = sys_get_temp_dir() . '/uplating_token_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);
        $this->tokenFile = $this->tmpDir . '/backup-github-token.enc';

        // 把令牌文件指到临时目录，测试绝不写真实 storage
        config(['backup.token_file' => $this->tokenFile]);
        config(['services.backup_github.token' => $this->envToken]);
    }

    protected function tearDown(): void
    {
        if ($this->tmpDir !== '' && is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . '/*') ?: [] as $path) {
                if (is_dir($path)) {
                    foreach (glob($path . '/*') ?: [] as $child) {
                        @unlink($child);
                    }
                    @rmdir($path);
                } else {
                    @unlink($path);
                }
            }
            @rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function test_保存令牌后加密落盘且文件内容不含明文(): void
    {
        Livewire::test(Backups::class)
            ->set('github_token', $this->onlineToken)
            ->call('saveBackupToken')
            ->assertHasNoErrors('github_token')
            ->assertSet('backup_token_saved', true)
            ->assertSet('github_token', '');

        $this->assertFileExists($this->tokenFile);
        $raw = (string) file_get_contents($this->tokenFile);
        $this->assertStringNotContainsString($this->onlineToken, $raw, '密文文件不得包含完整令牌');
        $this->assertStringNotContainsString('github_pat_', $raw, '密文文件不得包含令牌前缀');
        $this->assertSame($this->onlineToken, Crypt::decryptString($raw), '密文应可正确解密');
    }

    public function test_resolveToken优先在线令牌并回退环境变量(): void
    {
        $service = app(BackupService::class);

        // 未设置在线令牌：行为与旧部署完全一致
        $this->assertSame($this->envToken, $service->resolveToken());

        BackupService::storeToken($this->onlineToken);
        $this->assertSame($this->onlineToken, $service->resolveToken(), '在线令牌应优先于环境变量');
    }

    public function test_页面只显示脱敏尾号不回显完整令牌(): void
    {
        $component = Livewire::test(Backups::class)
            ->set('github_token', $this->onlineToken)
            ->call('saveBackupToken')
            ->assertSet('github_token_masked', '…' . substr($this->onlineToken, -4));
        // 保存后应显示最近更新时间；重新挂载同样能读到
        $this->assertNotSame('', $component->get('github_token_updated_at'));
        $this->assertNotSame('', Livewire::test(Backups::class)->get('github_token_updated_at'));

        $html = (string) $component->html();
        $this->assertStringNotContainsString($this->onlineToken, $html, '渲染结果不得出现完整令牌');
        $this->assertStringContainsString(substr($this->onlineToken, -4), $html, '渲染结果应显示尾号');
        $this->assertStringNotContainsString('value="github_pat_', $html, '输入框不得回显令牌');
    }

    public function test_清除令牌后回退环境变量(): void
    {
        $service = app(BackupService::class);
        BackupService::storeToken($this->onlineToken);
        $this->assertSame($this->onlineToken, $service->resolveToken());

        Livewire::test(Backups::class)
            ->call('clearBackupToken')
            ->assertSet('github_token_masked', '');

        $this->assertFileDoesNotExist($this->tokenFile);
        $this->assertSame($this->envToken, $service->resolveToken(), '清除后应回退到环境变量');
    }

    public function test_令牌不进入备份配置快照且不被打包(): void
    {
        BackupService::storeToken($this->onlineToken);

        $stage = $this->tmpDir . '/stage';
        mkdir($stage, 0755, true);
        $path = app(BackupService::class)->writeConfigSnapshot($stage);
        $json = (string) file_get_contents($path);

        $this->assertStringNotContainsString($this->onlineToken, $json);
        $this->assertStringNotContainsString('github_pat_', $json);
        $values = json_decode($json, true)['values'];
        $this->assertSame('***REDACTED***', $values['BACKUP_GITHUB_TOKEN'], '敏感键必须保持脱敏');

        foreach ((array) config('backup.include_paths', []) as $source) {
            $this->assertStringNotContainsString('backup-github-token', (string) $source, '令牌文件不得纳入备份包');
            $this->assertStringNotContainsString('.enc', (string) $source);
        }
    }

    public function test_格式非法的令牌被拒绝且不落盘(): void
    {
        Livewire::test(Backups::class)
            ->set('github_token', 'not-a-token')
            ->call('saveBackupToken')
            ->assertHasErrors('github_token');

        $this->assertFileDoesNotExist($this->tokenFile);
    }

    public function test_密文损坏时静默回退环境变量(): void
    {
        file_put_contents($this->tokenFile, 'corrupted-ciphertext');
        $service = app(BackupService::class);

        $this->assertSame($this->envToken, $service->resolveToken());
        $this->assertSame('', BackupService::maskedStoredToken());
    }

    public function test_实际推送使用在线令牌而非环境变量(): void
    {
        BackupService::storeToken($this->onlineToken);

        $gz = $this->tmpDir . '/backup_20260101_000000.sqlite.gz';
        file_put_contents($gz, gzencode('SQLite format 3 fixture'));
        Http::fake(['*' => Http::response(['sha' => 'abc123'], 200)]);

        $result = app(BackupService::class)->pushToGitHub($gz);

        $this->assertSame('ok', $result['status']);
        Http::assertSent(function ($request) {
            $auth = $request->header('Authorization');
            $auth = is_array($auth) ? implode(' ', $auth) : (string) $auth;

            return str_contains($auth, $this->onlineToken)
                && ! str_contains($auth, $this->envToken);
        });
    }
}
