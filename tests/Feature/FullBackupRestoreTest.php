<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\BackupService;
use App\Services\RestoreService;
use App\Support\BackupManifest;
use App\Support\TarPacker;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PDO;
use Tests\TestCase;

/**
 * 全量包端到端验收：双轨产物、内容完整、还原一致性、损坏包拒绝、路径穿越防护。
 *
 * 与 BackupTest 一样使用 DatabaseMigrations（VACUUM INTO 不能在事务内执行）。
 * 所有产物写到 sys_get_temp_dir()，并通过 useStoragePath / config 覆盖，
 * 绝不写真实 storage 工作区。
 */
class FullBackupRestoreTest extends TestCase
{
    use DatabaseMigrations;

    private string $tmpDir = '';

    private string $oldStoragePath = '';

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

        $this->tmpDir = sys_get_temp_dir() . '/uplating_full_test_' . uniqid();
        foreach (['app/public/brand', 'app/public/customers/1', 'app/public/customer-files', 'app/database', 'backups'] as $dir) {
            mkdir($this->tmpDir . '/' . $dir, 0755, true);
        }

        file_put_contents($this->tmpDir . '/app/.appkey', 'base64:original-app-key');
        file_put_contents($this->tmpDir . '/app/public/brand/logo.png', 'LOGO-ORIGINAL');
        file_put_contents($this->tmpDir . '/app/public/customers/1/id.png', 'CUSTOMER-ORIGINAL');
        file_put_contents($this->tmpDir . '/app/public/customer-files/shoukuan-ziliao.pdf', 'PAY-ORIGINAL');
        file_put_contents($this->tmpDir . '/app/database/database.sqlite', 'OLD-DATABASE');

        $this->oldStoragePath = app()->storagePath();
        app()->useStoragePath($this->tmpDir);

        config([
            'backup.dir' => $this->tmpDir . '/backups',
            'backup.full_dir' => $this->tmpDir . '/backups/full',
            'backup.restore_storage_path' => $this->tmpDir . '/app',
            'backup.rollback_dir' => $this->tmpDir . '/backups/rollback',
            'backup.include_paths' => [
                'app/.appkey' => $this->tmpDir . '/app/.appkey',
                'public/brand' => $this->tmpDir . '/app/public/brand',
                'public/customers' => $this->tmpDir . '/app/public/customers',
                'public/customer-files' => $this->tmpDir . '/app/public/customer-files',
            ],
            'database.connections.sqlite.database' => $this->tmpDir . '/app/database/database.sqlite',
            'services.backup_github.token' => null,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->oldStoragePath !== '') {
            app()->useStoragePath($this->oldStoragePath);
        }
        $this->deleteTree($this->tmpDir);
        parent::tearDown();
    }

    public function test_全量包与旧包双轨并存且内容齐全(): void
    {
        $result = app(BackupService::class)->run(true);

        // 旧链路：文件名、路径、内容一个不变
        $this->assertNotNull($result['local']);
        $this->assertStringEndsWith('.sqlite.gz', (string) $result['local']);
        $this->assertFileExists($this->tmpDir . '/backups/' . $result['local']);

        // 新链路：全量包 + 伴随校验文件
        $this->assertNotNull($result['full']);
        $tar = $this->tmpDir . '/backups/full/' . $result['full'];
        $this->assertFileExists($tar);
        $this->assertFileExists($tar . '.sha256');
        $this->assertSame('skipped', $result['remote']);
        $this->assertSame('skipped', $result['full_remote']);

        $stage = $this->tmpDir . '/unpacked';
        (new TarPacker())->unpack($tar, $stage, (array) config('backup.restore_roots'));

        foreach ([
            'database/database.sqlite',
            'app/.appkey',
            'public/brand/logo.png',
            'public/customers/1/id.png',
            'public/customer-files/shoukuan-ziliao.pdf',
            'config-snapshot.json',
            'manifest.json',
        ] as $rel) {
            $this->assertFileExists($stage . '/' . $rel, '全量包应包含：' . $rel);
        }
        $this->assertStringContainsString('SQLite format 3', (string) file_get_contents($stage . '/database/database.sqlite'));

        $manifest = BackupManifest::read($stage);
        $this->assertTrue(BackupManifest::verify($stage, $manifest), 'manifest 逐条目校验应通过');
        $paths = array_column($manifest['entries'], 'path');
        $this->assertContains('public/brand/logo.png', $paths);
        $this->assertContains('app/.appkey', $paths);

        $config = json_decode((string) file_get_contents($stage . '/config-snapshot.json'), true);
        $this->assertSame('***REDACTED***', $config['values']['BACKUP_GITHUB_TOKEN']);
        $this->assertSame('***REDACTED***', $config['values']['APP_KEY']);
        $this->assertSame('uplating-app', $config['deploy_constants']['container_app']);
    }

    public function test_还原端到端一致并留下回滚点(): void
    {
        $user = User::factory()->create(['name' => '待覆盖记录']);

        $result = app(BackupService::class)->run(true);
        $tar = $this->tmpDir . '/backups/full/' . $result['full'];

        // 模拟还原前的「新数据」：库与文件都已被改动
        User::query()->whereKey($user->id)->update(['name' => '还原前被改动']);
        file_put_contents($this->tmpDir . '/app/public/brand/logo.png', 'LOGO-CHANGED');
        file_put_contents($this->tmpDir . '/app/.appkey', 'base64:changed-app-key');
        file_put_contents($this->tmpDir . '/app/database/database.sqlite', 'OLD-DATABASE');

        $restored = app(RestoreService::class)->restore($tar, ['force' => true]);

        $this->assertTrue($restored['applied']);
        $this->assertNotEmpty($restored['rollback']);
        $this->assertFileExists((string) $restored['rollback']);
        $this->assertStringContainsString('restore_before_', (string) $restored['rollback']);
        $this->assertStringEndsWith('.sqlite.gz', (string) $restored['rollback']);

        $this->assertSame('LOGO-ORIGINAL', (string) file_get_contents($this->tmpDir . '/app/public/brand/logo.png'));
        $this->assertSame('base64:original-app-key', (string) file_get_contents($this->tmpDir . '/app/.appkey'));
        $this->assertSame('PAY-ORIGINAL', (string) file_get_contents($this->tmpDir . '/app/public/customer-files/shoukuan-ziliao.pdf'));

        $pdo = new PDO('sqlite:' . $this->tmpDir . '/app/database/database.sqlite');
        $name = $pdo->query("SELECT name FROM users WHERE id = {$user->id}")->fetchColumn();
        $this->assertSame('待覆盖记录', $name, '还原后数据库应恢复备份时的数据');

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_RESTORE_SUCCEEDED)->first();
        $this->assertNotNull($log);
    }

    public function test_dry_run只出摘要不改动任何数据(): void
    {
        $result = app(BackupService::class)->run(true);
        $tar = $this->tmpDir . '/backups/full/' . $result['full'];

        file_put_contents($this->tmpDir . '/app/public/brand/logo.png', 'LOGO-CHANGED');
        file_put_contents($this->tmpDir . '/app/database/database.sqlite', 'OLD-DATABASE');

        $preview = app(RestoreService::class)->restore($tar, ['dry_run' => true]);

        $this->assertFalse($preview['applied']);
        $this->assertTrue($preview['dry_run']);
        $this->assertGreaterThan(0, $preview['files']);
        $this->assertSame('LOGO-CHANGED', (string) file_get_contents($this->tmpDir . '/app/public/brand/logo.png'));
        $this->assertSame('OLD-DATABASE', (string) file_get_contents($this->tmpDir . '/app/database/database.sqlite'));
        $this->assertEmpty(glob($this->tmpDir . '/backups/rollback/*') ?: [], 'dry-run 不应创建回滚点');
    }

    public function test_损坏包整包校验拒绝还原(): void
    {
        $result = app(BackupService::class)->run(true);
        $tar = $this->tmpDir . '/backups/full/' . $result['full'];

        file_put_contents($this->tmpDir . '/app/public/brand/logo.png', 'LOGO-CHANGED');
        $bytes = file_get_contents($tar);
        $bytes[600] = chr(ord($bytes[600]) ^ 0xFF); // 只改一个数据字节，manifest 未变
        file_put_contents($tar, $bytes);

        try {
            app(RestoreService::class)->restore($tar, ['force' => true]);
            $this->fail('损坏包必须被拒绝');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SHA256', $e->getMessage());
        }

        $this->assertSame('LOGO-CHANGED', (string) file_get_contents($this->tmpDir . '/app/public/brand/logo.png'));
        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_RESTORE_FAILED)->first();
        $this->assertNotNull($log);
    }

    public function test_路径穿越包被拒绝(): void
    {
        $tar = $this->tmpDir . '/backups/evil.tar.gz';
        $this->writeArchiveWithEntry($tar, '../../pwned.txt', 'EVIL');

        try {
            app(RestoreService::class)->verify($tar);
            $this->fail('含 ../ 的归档条目必须被拒绝');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('路径', $e->getMessage());
        }

        $this->assertFileDoesNotExist($this->tmpDir . '/pwned.txt');
        $this->assertFileDoesNotExist(sys_get_temp_dir() . '/pwned.txt');
    }

    public function test_校验命令只读且可识别完整备份包(): void
    {
        $result = app(BackupService::class)->run(true);
        $tar = $this->tmpDir . '/backups/full/' . $result['full'];

        $this->artisan('app:backup:verify', ['file' => $tar])->assertSuccessful();
        $this->artisan('app:backup:restore', ['file' => $tar, '--dry-run' => true])->assertSuccessful();
        $this->assertSame('OLD-DATABASE', (string) file_get_contents($this->tmpDir . '/app/database/database.sqlite'));
    }

    public function test_校验后的临时解包目录会被清理且临时根目录受保护(): void
    {
        $result = app(BackupService::class)->run(true);
        $tar = $this->tmpDir . '/backups/full/' . $result['full'];

        $service = app(RestoreService::class);
        $summary = $service->verify($tar);
        $stage = (string) $summary['stage'];

        $this->assertDirectoryExists($stage);
        $this->assertFileExists($stage . '/app/.appkey', 'stage 内含 APP_KEY 副本，必须被清理');

        $service->cleanup($stage);
        $this->assertDirectoryDoesNotExist($stage, 'cleanup 必须真正删除临时 stage（含 macOS /var → /private/var 场景）');

        // 守卫不能误删系统临时根目录本身
        $service->cleanup(sys_get_temp_dir());
        $this->assertDirectoryExists(sys_get_temp_dir());
    }

    public function test_WAL模式下还原后新连接读到备份数据而非旧WAL页(): void
    {
        User::factory()->create([
            'name' => 'QA_WAL_BACKUP_USER',
            'email' => 'wal-backup@example.test',
        ]);

        $result = app(BackupService::class)->run(true);
        $tar = $this->tmpDir . '/backups/full/' . $result['full'];

        // 模拟「新环境」：真实文件型 WAL 库，且有未 checkpoint 的旧数据留在 -wal 中。
        $targetDb = $this->tmpDir . '/app/database/wal-target.sqlite';
        foreach ([$targetDb, $targetDb . '-wal', $targetDb . '-shm', $targetDb . '-journal'] as $file) {
            @unlink($file);
        }
        config(['database.connections.sqlite_wal' => [
            'driver' => 'sqlite',
            'database' => $targetDb,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'DEFERRED',
        ]]);

        \Illuminate\Support\Facades\Artisan::call('migrate', ['--database' => 'sqlite_wal', '--force' => true]);
        \Illuminate\Support\Facades\DB::connection('sqlite_wal')->statement('PRAGMA journal_mode=WAL');
        \Illuminate\Support\Facades\DB::connection('sqlite_wal')->table('users')->insert([
            'name' => 'NEW_ENV_OLD_USER',
            'email' => 'wal-old@example.test',
            'password' => bcrypt('old-password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertFileExists($targetDb . '-wal', '测试前置条件：WAL sidecar 应存在');

        // 不 purge：让旧连接保持打开，复现生产 WAL 场景。
        config(['database.default' => 'sqlite_wal']);

        $restored = app(RestoreService::class)->restore($tar, ['force' => true]);
        $this->assertTrue($restored['applied']);
        $this->assertNotEmpty($restored['rollback']);

        // 用全新 PDO 连接读取，避免复用 Laravel 连接掩盖旧 WAL 回放问题。
        $pdo = new PDO('sqlite:' . $targetDb);
        $names = $pdo->query('SELECT name FROM users')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('QA_WAL_BACKUP_USER', $names, '还原后应能读到备份中的用户');
        $this->assertNotContains('NEW_ENV_OLD_USER', $names, '还原后不应残留新环境旧数据');

        $logs = $pdo->query("SELECT action FROM activity_logs WHERE action = 'restore_succeeded'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertNotEmpty($logs, '还原成功日志应写入还原后的新库');
    }

    /**
     * 用与 TarPacker 相同的 ustar 头格式手工构造一个「路径穿越」恶意包。
     */
    private function writeArchiveWithEntry(string $outPath, string $entryName, string $content): void
    {
        $packer = new TarPacker();
        $method = new \ReflectionMethod(TarPacker::class, 'tarHeader');
        $header = $method->invoke($packer, $entryName, strlen($content), time(), false);
        $padding = (512 - (strlen($content) % 512)) % 512;
        $raw = $header . $content . str_repeat("\0", $padding) . str_repeat("\0", 1024);

        file_put_contents($outPath, gzencode($raw, 9));
        file_put_contents($outPath . '.sha256', hash_file('sha256', $outPath) . '  ' . basename($outPath) . "\n");
    }

    private function deleteTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir() && ! $item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
