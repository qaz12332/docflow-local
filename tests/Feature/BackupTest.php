<?php

namespace Tests\Feature;

use App\Livewire\Backups;
use App\Livewire\Settings;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\BackupService;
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

    public function test_设置页备份按钮使用VACUUM_INTO不再copy(): void
    {
        Livewire::test(Settings::class)->call('createBackup');

        $files = glob($this->tmpDir . '/backup_*.sqlite') ?: [];
        $this->assertNotEmpty($files, '设置页备份应生成 .sqlite 快照');

        $pdo = new PDO('sqlite:' . $files[0]);
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(), '快照应为有效 SQLite');

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('设置页手动备份', (string) $log->description);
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
