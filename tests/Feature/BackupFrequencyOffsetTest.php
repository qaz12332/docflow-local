<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Services\BackupService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * v3.4.0 备份频率错开：
 * ① 轻量 app:backup --database-only 只做数据库链路，绝不生成/推送全量包；
 * ② 默认与手动 app:backup 仍两份都做（旧行为回归）；
 * ③ 定时任务两条并存：每 6 小时轻量 + 每日 03:00 完整。
 *
 * 沿用 BackupTest 的 DatabaseMigrations：VACUUM INTO 不能在事务内执行。
 */
class BackupFrequencyOffsetTest extends TestCase
{
    use DatabaseMigrations;

    private string $tmpDir = '';

    /**
     * 覆盖 trait 默认实现：:memory: 库随连接销毁，无需 migrate:rollback 收尾。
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

        $this->tmpDir = sys_get_temp_dir() . '/uplating_backup_offset_' . uniqid();
        mkdir($this->tmpDir . '/full', 0755, true);
        config([
            'backup.dir' => $this->tmpDir,
            'backup.full_dir' => $this->tmpDir . '/full',
            'backup.keep_local' => 20,
            'backup.keep_remote' => 30,
            'backup.token_file' => $this->tmpDir . '/token.enc',
            'services.backup_github.token' => null,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->tmpDir !== '' && is_dir($this->tmpDir)) {
            $this->deleteTree($this->tmpDir);
        }
        parent::tearDown();
    }

    public function test_轻量命令只生成数据库备份不生成全量包(): void
    {
        $this->artisan('app:backup', ['--database-only' => true])
            ->expectsOutputToContain('自包含全量包：skipped（轻量模式')
            ->expectsOutputToContain('GitHub 云端（全量包）：skipped（轻量模式')
            ->assertSuccessful();

        $gzFiles = glob($this->tmpDir . '/*.sqlite.gz') ?: [];
        $this->assertCount(1, $gzFiles, '轻量模式仍应生成 1 份数据库快照');
        $this->assertSame([], glob($this->tmpDir . '/full/full_*.tar.gz') ?: [], '轻量模式不得生成全量包');
        $this->assertSame([], glob($this->tmpDir . '/full/full_*.tar.gz.sha256') ?: []);

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('轻量模式', (string) $log->description);
        $this->assertNull(ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_FAILED)->first());
    }

    public function test_默认与手动命令仍两份都做(): void
    {
        $this->artisan('app:backup')
            ->expectsOutputToContain('自包含全量包：full_')
            ->assertSuccessful();
        $this->assertCount(1, glob($this->tmpDir . '/full/full_*.tar.gz') ?: []);
        $this->assertCount(1, glob($this->tmpDir . '/full/full_*.tar.gz.sha256') ?: []);

        $this->artisan('app:backup', ['--manual' => true])
            ->expectsOutputToContain('自包含全量包：full_')
            ->assertSuccessful();
        $this->assertNotEmpty(glob($this->tmpDir . '/full/full_*.tar.gz') ?: []);
        $this->assertSame(
            2,
            ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->count()
        );
    }

    public function test_run轻量模式数据库链路完整且全量链路零调用(): void
    {
        $service = \Mockery::mock(BackupService::class)->makePartial();
        $service->shouldNotReceive('buildFullPackage', '全量链路不得被调用');
        $service->shouldNotReceive('pushArtifact', '轻量模式不应推送全量包（无令牌，数据库推送也不应触发）');

        $result = $service->run(false, false);

        $this->assertFalse($result['with_full']);
        $this->assertFalse($result['manual']);
        $this->assertNotNull($result['local']);
        $this->assertFileExists($this->tmpDir . '/' . $result['local']);
        $this->assertSame('skipped', $result['full']);
        $this->assertNull($result['full_checksum']);
        $this->assertSame('skipped', $result['full_remote']);
        $this->assertSame(0, $result['pruned_full']);
        $this->assertSame(0, $result['pruned_full_remote']);
        $this->assertSame([], glob($this->tmpDir . '/full/full_*.tar.gz') ?: []);

        // VACUUM INTO 一致性快照语义未降级：gzip 解开仍是完整 SQLite（含业务表）。
        $unzipped = gzdecode((string) file_get_contents($this->tmpDir . '/' . $result['local']));
        $this->assertStringContainsString('SQLite format 3', (string) $unzipped);
        $verify = $this->tmpDir . '/verify_lightweight.sqlite';
        file_put_contents($verify, $unzipped);
        $pdo = new \PDO('sqlite:' . $verify);
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")
            ->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertContains('users', $tables);
        $this->assertContains('activity_logs', $tables);
    }

    public function test_轻量模式仍推送数据库快照且零全量包云端请求(): void
    {
        config(['services.backup_github' => [
            'token' => 'ghp_test_123',
            'owner' => 'qaz12332',
            'repo' => 'uplating-backup',
            'branch' => 'main',
        ]]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/full/')) {
                return Http::response(['message' => '全量目录不应被访问'], 500);
            }
            if ($request->method() === 'GET') {
                return Http::response(['message' => 'Not Found'], 404);
            }
            if ($request->method() === 'PUT') {
                return Http::response(['content' => ['sha' => 'new-sha']], 201);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([], 200);
            }

            return Http::response([], 404);
        });

        $result = app(BackupService::class)->run(false, false);

        $this->assertSame('ok', $result['remote'], '数据库云端推送必须照常执行');
        $this->assertSame('skipped', $result['full_remote']);
        $this->assertSame([], $result['warnings']);
        Http::assertSent(fn ($request): bool => $request->method() === 'PUT'
            && str_ends_with($request->url(), '.sqlite.gz'));
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/full/'));
    }

    public function test_调度器注册轻量六小时与每日完整两条(): void
    {
        $this->app->make(ConsoleKernel::class)->bootstrap();

        $events = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            fn ($event): bool => str_contains((string) $event->command, 'app:backup')
        ));

        $this->assertCount(2, $events, '应有轻量 + 完整两条 app:backup 调度');

        $light = null;
        $full = null;
        foreach ($events as $event) {
            if (str_contains((string) $event->command, '--database-only')) {
                $light = $event;
            } else {
                $full = $event;
            }
        }

        $this->assertNotNull($light);
        $this->assertNotNull($full);
        $this->assertSame('0 */6 * * *', $light->expression, '轻量模式默认每 6 小时');
        $this->assertSame('0 3 * * *', $full->expression, '完整备份仍每日 03:00');
        $this->assertTrue($light->withoutOverlapping);
        $this->assertTrue($full->withoutOverlapping);
    }

    public function test_轻量间隔读取配置并收敛到合法范围(): void
    {
        $cases = [
            4 => '0 */4 * * *',
            24 => '0 0 * * *',
            0 => '0 */1 * * *', // 非法值收敛到 1 小时，而不是 '*/0'
        ];

        foreach ($cases as $hours => $expectedExpression) {
            config(['backup.db_interval_hours' => $hours]);
            $schedule = new Schedule();
            \Illuminate\Support\Facades\Schedule::swap($schedule);
            require base_path('routes/console.php');

            $light = array_values(array_filter(
                $schedule->events(),
                fn ($event): bool => str_contains((string) $event->command, '--database-only')
            ));

            $this->assertCount(1, $light);
            $this->assertSame($expectedExpression, $light[0]->expression);
        }
    }

    /**
     * 递归清理临时目录（含 full 子目录）。
     */
    private function deleteTree(string $dir): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
