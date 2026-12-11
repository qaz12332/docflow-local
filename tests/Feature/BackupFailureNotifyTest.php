<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 失败告警验收（P1-1）：401/403 语义化提示 + 「本地成功、云端失败」区分。
 */
class BackupFailureNotifyTest extends TestCase
{
    use DatabaseMigrations;

    private string $tmpDir = '';

    /**
     * 覆盖 trait 默认实现：VACUUM INTO 不能在事务内执行。
     */
    protected function runDatabaseMigrations()
    {
        $this->beforeRefreshingDatabase();
        $this->refreshTestDatabase();
        $this->afterRefreshingDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/uplating_notify_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);
        config([
            'backup.dir' => $this->tmpDir,
            'backup.full_dir' => $this->tmpDir . '/full',
            'services.backup_github' => [
                'token' => 'ghp_test_only',
                'owner' => 'qaz12332',
                'repo' => 'uplating-backup',
                'branch' => 'main',
                'path_prefix' => 'uplating',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . '/*') ?: [] as $path) {
                if (is_dir($path)) {
                    foreach (glob($path . '/*') ?: [] as $inner) {
                        @unlink($inner);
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

    public function test_401明确提示令牌失效并写明本地已成功(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Bad credentials'], 401)]);

        try {
            app(BackupService::class)->run(true);
            $this->fail('401 必须抛出异常，杜绝静默失败');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('令牌失效', $e->getMessage());
            $this->assertStringContainsString('401', $e->getMessage());
        }

        $failed = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_FAILED)->first();
        $this->assertNotNull($failed);
        $this->assertStringContainsString('令牌失效', (string) $failed->description);
        $this->assertStringContainsString('本地备份已成功', (string) $failed->description);

        $this->assertNotEmpty(glob($this->tmpDir . '/backup_*.sqlite.gz') ?: [], '本地数据库备份不应因云端失败而回滚');
        $this->assertNotEmpty(glob($this->tmpDir . '/full/full_*.tar.gz') ?: [], '本地全量包不应因云端失败而回滚');
    }

    public function test_403明确提示权限不足(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Forbidden'], 403)]);

        try {
            app(BackupService::class)->run(true);
            $this->fail('403 必须抛出异常');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('权限不足', $e->getMessage());
            $this->assertStringContainsString('403', $e->getMessage());
        }

        $failed = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_FAILED)->first();
        $this->assertNotNull($failed);
        $this->assertStringContainsString('权限不足', (string) $failed->description);
    }

    public function test_命令输出把本地成功与云端失败分开提示(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Bad credentials'], 401)]);

        $this->artisan('app:backup')
            ->expectsOutputToContain('令牌失效')
            ->expectsOutputToContain('本地数据库备份已成功')
            ->assertExitCode(1);
    }
}
