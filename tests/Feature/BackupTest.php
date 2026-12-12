<?php

namespace Tests\Feature;

use App\Livewire\Backups;
use App\Livewire\Settings;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\BackupService;
use App\Services\RestoreService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

/**
 * T04 备份（B-01 / B-02 / B-03）：VACUUM INTO 一致性快照、gzip、保留策略、
 * GitHub 推送（Http::fake）、命令埋点、Backups 页、Settings 重构。
 *
 * 为什么用 DatabaseMigrations 而不是 RefreshDatabase：
 * VACUUM INTO 不能在事务内执行（SQLite 硬限制），而 RefreshDatabase 会把每个测试包在事务里。
 */
class BackupTest extends TestCase
{
    use DatabaseMigrations;

    private string $tmpDir = '';

    /**
     * 覆盖 trait 默认实现：不注册 migrate:rollback 收尾。
     *
     * 原因：:memory: 库随连接销毁，本就不需要回滚清理（当前版本 migrate/rollback/fresh
     * 均已验证可用；此处只是省去对内存库无意义的收尾步骤）。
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

        $this->tmpDir = sys_get_temp_dir() . '/uplating_backup_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);
        config(['backup.dir' => $this->tmpDir]);
        config(['backup.keep_local' => 20]);
        config(['backup.keep_remote' => 30]);
        // 默认 GitHub 未配置（本地成功 + 远端 skipped）
        config(['services.backup_github.token' => null]);
    }

    protected function tearDown(): void
    {
        if ($this->tmpDir !== '' && is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function test_快照包含全部表(): void
    {
        $path = app(BackupService::class)->snapshot();

        $this->assertFileExists($path);
        $pdo = new PDO('sqlite:' . $path);
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")
            ->fetchAll(PDO::FETCH_COLUMN);

        $live = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
        $this->assertSame(count($live), count($tables), '快照应包含全部表');
        $this->assertContains('users', $tables);
        $this->assertContains('activity_logs', $tables);
    }

    public function test_压缩后可解压且内容为有效SQLite(): void
    {
        $service = app(BackupService::class);
        $raw = $service->snapshot();
        $gz = $service->compress($raw);

        $this->assertFileExists($gz);
        $this->assertFileDoesNotExist($raw, '压缩后应删除未压缩快照');

        $uncompressed = gzdecode((string) file_get_contents($gz));
        $this->assertStringContainsString('SQLite format 3', (string) $uncompressed, 'gzip 解压后应是有效 SQLite');

        $verify = $this->tmpDir . '/verify.sqlite';
        file_put_contents($verify, $uncompressed);
        $pdo = new PDO('sqlite:' . $verify);
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(), '快照内容应完整（含默认管理员）');
    }

    public function test_本地保留策略超过keep_local删旧(): void
    {
        config(['backup.keep_local' => 3]);
        $service = app(BackupService::class);

        foreach ([
            'backup_20260801_000000.sqlite.gz',
            'backup_20260802_000000.sqlite.gz',
            'backup_20260803_000000.sqlite.gz',
            'backup_20260804_000000.sqlite.gz',
            'backup_20260805_000000.sqlite.gz',
        ] as $name) {
            file_put_contents($this->tmpDir . '/' . $name, 'x');
        }

        $removed = $service->pruneLocal(3);
        $this->assertSame(2, $removed, '应删除最旧的 2 份');

        $remaining = array_map('basename', glob($this->tmpDir . '/*.sqlite.gz') ?: []);
        sort($remaining);
        $this->assertSame([
            'backup_20260803_000000.sqlite.gz',
            'backup_20260804_000000.sqlite.gz',
            'backup_20260805_000000.sqlite.gz',
        ], $remaining, '应保留最新 3 份');
    }

    public function test_未配置GitHub时本地成功远端skipped(): void
    {
        $result = app(BackupService::class)->run(true);

        $this->assertNotNull($result['local']);
        $this->assertSame('skipped', $result['remote']);
        $this->assertFileExists($this->tmpDir . '/' . $result['local']);

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('skipped', (string) $log->description);
    }

    public function test_配置GitHub时推送成功(): void
    {
        $this->configureGithub();

        Http::fake(function ($request) {
            if ($request->method() === 'GET') {
                if (str_ends_with($request->url(), '.sqlite.gz')) {
                    return Http::response(['sha' => 'abc123'], 200); // 单文件已存在 → 覆盖
                }
                // 目录列表（pruneRemote）
                return Http::response([
                    ['type' => 'file', 'name' => 'backup_20260805_000000.sqlite.gz', 'sha' => 'abc123'],
                ], 200);
            }
            if ($request->method() === 'PUT') {
                return Http::response(['content' => ['sha' => 'newsha123']], 201);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([], 200);
            }

            return Http::response([], 404);
        });

        $result = app(BackupService::class)->run(true);

        $this->assertNotNull($result['local']);
        $this->assertNotSame('skipped', $result['remote']);

        // PUT 请求体断言（旧链路）：branch、sha（来自 GET）、base64 内容是 gzip 可解压的 SQLite。
        // 双轨制后还会有 full_*.tar.gz / .sha256 的 PUT，它们走独立断言，不能混在一起。
        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT' || ! str_ends_with($request->url(), '.sqlite.gz')) {
                return false;
            }
            $body = $request->data();
            $this->assertSame('main', $body['branch']);
            $this->assertSame('abc123', $body['sha']);
            $unzipped = gzdecode((string) base64_decode((string) $body['content'], true));
            $this->assertStringContainsString('SQLite format 3', (string) $unzipped);

            return true;
        });

        // 新链路：全量包推 backups/uplating/full/，解开后仍是标准 tar.gz。
        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT' || ! str_ends_with($request->url(), '.tar.gz')) {
                return false;
            }
            $body = $request->data();
            $this->assertSame('main', $body['branch']);
            $tar = gzdecode((string) base64_decode((string) $body['content'], true));
            $this->assertStringContainsString('SQLite format 3', (string) $tar);

            return true;
        });

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('GitHub', (string) $log->description);
    }

    public function test_配置GitHub时远端文件不存在视为新建(): void
    {
        $this->configureGithub();

        Http::fake(function ($request) {
            if ($request->method() === 'GET') {
                // 文件/目录都不存在 → 404（正常，视为新建；绝不能因 retry 抛异常）
                return Http::response(['message' => 'Not Found'], 404);
            }
            if ($request->method() === 'PUT') {
                return Http::response(['content' => ['sha' => 'newsha123']], 201);
            }

            return Http::response([], 404);
        });

        $result = app(BackupService::class)->run(true);

        $this->assertNotNull($result['local']);
        $this->assertNotSame('skipped', $result['remote']);

        // PUT 请求体不应带 sha（首次新建）
        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT') {
                return false;
            }
            $this->assertArrayNotHasKey('sha', $request->data());

            return true;
        });
    }

    public function test_配置GitHub时推送失败写backup_failed日志(): void
    {
        $this->configureGithub();
        Http::fake(['*' => Http::response(['message' => 'Bad credentials'], 401)]);

        try {
            app(BackupService::class)->run(true);
            $this->fail('GitHub 认证失败应抛出异常');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('GitHub', $e->getMessage());
        }

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_FAILED)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('GitHub', (string) $log->description);
    }

    public function test_app_backup命令成功写backup_succeeded日志(): void
    {
        $this->artisan('app:backup')->assertSuccessful();

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->first();
        $this->assertNotNull($log);
        $this->assertNotNull($log->subject_label);
        $this->assertStringEndsWith('.sqlite.gz', (string) $log->subject_label);

        $this->assertNotEmpty(glob($this->tmpDir . '/*.sqlite.gz') ?: [], '本地应生成 .sqlite.gz');
    }

    public function test_app_backup命令失败写backup_failed日志(): void
    {
        // backup.dir 指向一个「文件」而非目录 → mkdir 失败 → snapshot 抛异常
        file_put_contents($this->tmpDir . '/blocked', 'i am a file, not a dir');
        config(['backup.dir' => $this->tmpDir . '/blocked']);

        $this->artisan('app:backup')->assertExitCode(1);

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_FAILED)->first();
        $this->assertNotNull($log);
    }

    public function test_备份页管理员可访问并立即备份(): void
    {
        $this->get(route('backups.index'))->assertOk()->assertSee('备份管理');

        Livewire::test(Backups::class)->call('runNow');

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->first();
        $this->assertNotNull($log, '立即备份应产生 backup_succeeded 日志');
    }

    public function test_备份页非管理员403(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member);

        $this->get(route('backups.index'))->assertForbidden();
    }

    public function test_设置页已移除备份与令牌区块且备份页承接令牌配置(): void
    {
        $html = (string) Livewire::test(Settings::class)->html();

        $this->assertStringNotContainsString(route('backups.index'), $html, '设置页不再保留备份管理跳转入口');
        $this->assertStringNotContainsString('前往备份管理', $html);
        $this->assertStringNotContainsString('数据备份与还原', $html);
        $this->assertStringNotContainsString('wire:click="createBackup"', $html);
        $this->assertStringNotContainsString('wire:click="restoreBackup', $html);
        $this->assertStringNotContainsString('wire:click="uploadBackup"', $html);
        $this->assertStringNotContainsString('wire:model="restoreUpload"', $html);
        $this->assertStringNotContainsString('云端备份令牌', $html);
        $this->assertStringNotContainsString('wire:click="saveBackupToken"', $html);

        // 令牌区块迁入备份管理页，行为不变
        $backupHtml = (string) Livewire::test(Backups::class)->html();
        $this->assertStringContainsString('云端备份令牌', $backupHtml);
        $this->assertStringContainsString('wire:click="saveBackupToken"', $backupHtml);
    }

    /**
     * 回归：GitHub Contents API 删除文件必须带 sha，否则 422 `"sha" wasn't supplied`。
     * 列目录条目自带 sha 时，DELETE body 必须原样带上。
     */
    public function test_删除云端旧备份时DELETE请求带列目录返回的sha(): void
    {
        $this->configureGithub();
        config(['backup.keep_remote' => 1]);

        Http::fake(function ($request) {
            $url = $request->url();
            if ($request->method() === 'GET') {
                if (str_ends_with($url, '.tar.gz') || str_ends_with($url, '.sha256')) {
                    return Http::response(['message' => 'Not Found'], 404);
                }
                if (str_ends_with($url, '.sqlite.gz')) {
                    return Http::response(['sha' => 'new-file-sha'], 200);
                }
                if (str_contains($url, '/backups/uplating/full')) {
                    return Http::response([], 404);
                }

                return Http::response([
                    ['type' => 'file', 'name' => 'backup_20260801_000000.sqlite.gz', 'sha' => 'old-sha-111'],
                    ['type' => 'file', 'name' => 'backup_20260802_000000.sqlite.gz', 'sha' => 'new-sha-222'],
                ], 200);
            }
            if ($request->method() === 'PUT') {
                return Http::response(['content' => ['sha' => 'new-file-sha']], 201);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([], 200);
            }

            return Http::response([], 404);
        });

        $result = app(BackupService::class)->run(true);

        $this->assertSame([], $result['warnings'], '正常清理不应产生警告');
        $this->assertSame(1, $result['pruned_remote']);

        $deleteFound = false;
        Http::assertSent(function ($request) use (&$deleteFound) {
            if ($request->method() !== 'DELETE'
                || ! str_ends_with($request->url(), 'backup_20260801_000000.sqlite.gz')) {
                return false;
            }
            $deleteFound = true;
            $body = $request->data();
            $this->assertSame('old-sha-111', $body['sha'], 'DELETE 必须携带待删文件的 blob sha');
            $this->assertSame('Prune old backup backup_20260801_000000.sqlite.gz', $body['message']);

            return true;
        });
        $this->assertTrue($deleteFound, '应发出删除最旧备份的 DELETE 请求');
    }

    /**
     * 回归兜底：列目录条目不含 sha 时，删除前单独 GET 该文件取 sha。
     */
    public function test_列目录无sha时删除前单独GET取sha(): void
    {
        $this->configureGithub();
        config(['backup.keep_remote' => 1]);

        Http::fake(function ($request) {
            $url = $request->url();
            if ($request->method() === 'GET') {
                if (str_ends_with($url, '.tar.gz') || str_ends_with($url, '.sha256')) {
                    return Http::response(['message' => 'Not Found'], 404);
                }
                if (str_ends_with($url, 'backup_20260801_000000.sqlite.gz')) {
                    return Http::response(['sha' => 'fallback-sha-from-get'], 200);
                }
                if (str_ends_with($url, '.sqlite.gz')) {
                    return Http::response(['sha' => 'new-file-sha'], 200);
                }
                if (str_contains($url, '/backups/uplating/full')) {
                    return Http::response([], 404);
                }

                // 目录列表故意不带 sha
                return Http::response([
                    ['type' => 'file', 'name' => 'backup_20260801_000000.sqlite.gz'],
                    ['type' => 'file', 'name' => 'backup_20260802_000000.sqlite.gz'],
                ], 200);
            }
            if ($request->method() === 'PUT') {
                return Http::response(['content' => ['sha' => 'new-file-sha']], 201);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([], 200);
            }

            return Http::response([], 404);
        });

        $result = app(BackupService::class)->run(true);

        $this->assertSame([], $result['warnings']);
        $this->assertSame(1, $result['pruned_remote']);

        $deleteFound = false;
        Http::assertSent(function ($request) use (&$deleteFound) {
            if ($request->method() !== 'DELETE'
                || ! str_ends_with($request->url(), 'backup_20260801_000000.sqlite.gz')) {
                return false;
            }
            $deleteFound = true;
            $this->assertSame('fallback-sha-from-get', $request->data()['sha'] ?? null);

            return true;
        });
        $this->assertTrue($deleteFound);
    }

    /**
     * 回归：删除旧备份失败（模拟历史 422）必须降级为警告，不影响整体备份成败。
     */
    public function test_云端清理旧备份失败降级为警告不导致整体失败(): void
    {
        $this->configureGithub();
        config(['backup.keep_remote' => 1]);

        Http::fake(function ($request) {
            $url = $request->url();
            if ($request->method() === 'GET') {
                if (str_ends_with($url, '.tar.gz') || str_ends_with($url, '.sha256')) {
                    return Http::response(['message' => 'Not Found'], 404);
                }
                if (str_ends_with($url, '.sqlite.gz')) {
                    return Http::response(['sha' => 'new-file-sha'], 200);
                }
                if (str_contains($url, '/backups/uplating/full')) {
                    return Http::response([], 404);
                }

                return Http::response([
                    ['type' => 'file', 'name' => 'backup_20260801_000000.sqlite.gz', 'sha' => 'old-sha-111'],
                    ['type' => 'file', 'name' => 'backup_20260802_000000.sqlite.gz', 'sha' => 'new-sha-222'],
                ], 200);
            }
            if ($request->method() === 'PUT') {
                return Http::response(['content' => ['sha' => 'new-file-sha']], 201);
            }
            if ($request->method() === 'DELETE') {
                return Http::response(['message' => "\"sha\" wasn't supplied."], 422);
            }

            return Http::response([], 404);
        });

        // run() 不应因 prune 失败抛异常
        $result = app(BackupService::class)->run(true);

        $this->assertNotNull($result['local'], '本地数据库备份仍应成功');
        $this->assertNotNull($result['full'], '本地全量包仍应成功');
        $this->assertSame('ok', $result['remote'], '新包推送成功');
        $this->assertSame('ok', $result['full_remote'], '新全量包推送成功');
        $this->assertNotEmpty($result['warnings'], 'result 应标记警告');
        $this->assertStringContainsString(
            '删除旧备份失败',
            implode(' ', array_map('strval', $result['warnings']))
        );

        $success = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->first();
        $this->assertNotNull($success, '清理失败不应写 backup_failed');
        $this->assertNull(ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_FAILED)->first());
        $this->assertStringContainsString('警告', (string) $success->description);

        // 命令层必须把警告输出给用户
        $this->artisan('app:backup')->expectsOutputToContain('警告')->assertSuccessful();
    }

    public function test_备份页全量包还原按钮复用RestoreService并传入正确路径(): void
    {
        $fullDir = $this->tmpDir . '/full';
        if (! is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }
        config(['backup.full_dir' => $fullDir]);
        $name = 'full_20260101_000000.tar.gz';
        $path = $fullDir . '/' . $name;
        file_put_contents($path, 'dummy-package');

        $stage = sys_get_temp_dir() . '/uplating_restore_stage_mock';
        $restore = \Mockery::mock(RestoreService::class);
        $restore->shouldReceive('verify')->once()->with($path)->andReturn(['stage' => $stage]);
        $restore->shouldReceive('cleanup')->once()->with($stage);
        // 关键：必须显式确认，且绝不使用 force 绕过安全校验
        $restore->shouldReceive('restore')->once()->with($path, ['confirmed' => true])
            ->andReturn(['applied' => true, 'rollback' => $this->tmpDir . '/restore_before_mock.sqlite.gz']);
        $this->app->instance(RestoreService::class, $restore);

        $component = Livewire::test(Backups::class);
        $html = (string) $component->html();
        $this->assertStringContainsString('wire:click="restoreFull', $html, '全量包应有还原按钮');
        $this->assertStringContainsString('wire:confirm=', $html, '还原按钮必须有二次确认');

        $component->call('restoreFull', $name);
        $this->assertStringContainsString('还原完成', (string) $component->get('message'));
    }

    public function test_备份页没有全量包时提示先备份(): void
    {
        config(['backup.full_dir' => $this->tmpDir . '/full']);

        Livewire::test(Backups::class)
            ->assertOk()
            ->assertSee('暂无全量备份包，请先点击立即备份');
    }

    public function test_还原拒绝非法备份包文件名且不调用RestoreService(): void
    {
        $restore = \Mockery::mock(RestoreService::class);
        $restore->shouldNotReceive('verify');
        $restore->shouldNotReceive('restore');
        $this->app->instance(RestoreService::class, $restore);

        $component = Livewire::test(Backups::class)->call('restoreFull', '../../etc/passwd');
        $this->assertStringContainsString('非法', (string) $component->get('message'));
    }

    private function configureGithub(): void
    {
        config(['services.backup_github' => [
            'token' => 'ghp_test_123',
            'owner' => 'qaz12332',
            'repo' => 'uplating-backup',
            'branch' => 'main',
            'path_prefix' => 'uplating',
        ]]);
    }
}
