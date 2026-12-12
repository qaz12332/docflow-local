<?php

namespace Tests\Feature;

use App\Livewire\Backups;
use App\Models\User;
use App\Services\BackupService;
use App\Services\RestoreService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

/**
 * 备份管理页统一还原入口验收。
 *
 * 关键纪律：校验 → 回滚点 → 覆盖，顺序不能颠倒；全程只用临时目录和临时库，
 * 不写真实 storage，也不碰客户数据。
 */
class BackupRestoreEntryTest extends TestCase
{
    use DatabaseMigrations;

    private string $tmpDir = '';

    /**
     * :memory: 库随连接销毁，无需 migrate:rollback 收尾。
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

        $this->tmpDir = sys_get_temp_dir() . '/uplating_restore_entry_' . uniqid();
        foreach (['backups', 'backups/full', 'backups/rollback', 'app/database'] as $dir) {
            mkdir($this->tmpDir . '/' . $dir, 0755, true);
        }
        config([
            'backup.dir' => $this->tmpDir . '/backups',
            'backup.full_dir' => $this->tmpDir . '/backups/full',
            'backup.rollback_dir' => $this->tmpDir . '/backups/rollback',
        ]);
    }

    protected function tearDown(): void
    {
        $this->deleteTree($this->tmpDir);
        parent::tearDown();
    }

    public function test_还原入口不依赖全量包且每条备份都有带确认的还原按钮(): void
    {
        // 列表里只有普通数据库备份，没有任何全量包——正是用户遇到的场景。
        file_put_contents($this->tmpDir . '/backups/backup_20261211_000000.sqlite.gz', 'dummy');

        $html = (string) Livewire::test(Backups::class)->html();

        $this->assertStringContainsString('从备份包还原', $html, '应有始终可见的统一还原区域');
        $this->assertStringContainsString('wire:model="restoreUpload"', $html);
        $this->assertStringContainsString('wire:click="uploadAndRestore"', $html);
        $this->assertStringContainsString('wire:click="restoreDatabase(', $html, '数据库备份行也应有还原按钮');
        $this->assertStringContainsString('自动备份当前数据', $html);
        $this->assertConfirmCountAtLeast($html, 2);
    }

    public function test_数据库还原先建回滚点再覆盖且回滚点保存还原前数据(): void
    {
        [$target, $userId] = $this->prepareDatabaseFixtures();

        $component = Livewire::test(Backups::class)
            ->call('restoreDatabase', 'backup_fixture_20261211_000000.sqlite.gz');

        $this->assertStringContainsString('已还原数据库', (string) $component->get('message'));
        $this->assertStringContainsString('回滚点', (string) $component->get('message'));

        $rollbacks = glob($this->tmpDir . '/backups/rollback/restore_before_*.sqlite.gz') ?: [];
        $this->assertCount(1, $rollbacks, '覆盖前必须且只生成一个回滚点');
        $rollbackData = (string) gzdecode((string) file_get_contents($rollbacks[0]));
        $this->assertStringContainsString('BEFORE-RESTORE', $rollbackData, '回滚点必须保存覆盖前的数据');

        $pdo = new PDO('sqlite:' . $target);
        $name = $pdo->query('SELECT name FROM users WHERE id = ' . $userId)->fetchColumn();
        $this->assertSame('FROM-BACKUP', $name, '目标库应被备份内容覆盖');
    }

    public function test_非法sqlite拒绝还原且不建回滚点不覆盖当前库(): void
    {
        [$target, $userId] = $this->prepareDatabaseFixtures();
        $name = 'backup_bad_20261211_000000.sqlite.gz';
        file_put_contents(
            $this->tmpDir . '/backups/' . $name,
            gzencode('THIS-IS-NOT-SQLITE', 9)
        );

        $component = Livewire::test(Backups::class)->call('restoreDatabase', $name);

        $this->assertStringContainsString('不是有效的 SQLite', (string) $component->get('message'));
        $this->assertSame([], glob($this->tmpDir . '/backups/rollback/*') ?: [], '校验失败不应创建回滚点');
        $pdo = new PDO('sqlite:' . $target);
        $this->assertSame(
            'BEFORE-RESTORE',
            $pdo->query('SELECT name FROM users WHERE id = ' . $userId)->fetchColumn(),
            '非法备份不得覆盖当前库'
        );
    }

    public function test_回滚点创建失败立即中止不覆盖数据库(): void
    {
        [$target, $userId] = $this->prepareDatabaseFixtures();

        $backup = \Mockery::mock(BackupService::class)->makePartial();
        $backup->shouldReceive('snapshot')->with('restore_before_')
            ->andThrow(new \RuntimeException('创建回滚点失败：磁盘写入错误'));
        $this->app->instance(BackupService::class, $backup);

        $component = Livewire::test(Backups::class)
            ->call('restoreDatabase', 'backup_fixture_20261211_000000.sqlite.gz');

        $this->assertStringContainsString('回滚点', (string) $component->get('message'));
        $pdo = new PDO('sqlite:' . $target);
        $this->assertSame(
            'BEFORE-RESTORE',
            $pdo->query('SELECT name FROM users WHERE id = ' . $userId)->fetchColumn(),
            '回滚点失败时绝不能覆盖数据库'
        );
    }

    public function test_数据库备份文件名白名单拒绝路径穿越与全量包(): void
    {
        Livewire::test(Backups::class)->call('restoreDatabase', '../../etc/passwd')
            ->assertSet('message', '还原失败：非法的数据库备份文件名');

        Livewire::test(Backups::class)->call('restoreDatabase', 'full_20261211.tar.gz')
            ->assertSet('message', '还原失败：非法的数据库备份文件名');
    }

    public function test_全量包还原仍复用RestoreService且显式confirmed(): void
    {
        $path = $this->tmpDir . '/backups/full/full_20261211_000000.tar.gz';
        file_put_contents($path, 'dummy-package');

        $restore = \Mockery::mock(RestoreService::class);
        $restore->shouldReceive('verify')->once()->with($path)->andReturn(['stage' => '']);
        $restore->shouldReceive('restore')->once()->with($path, ['confirmed' => true])
            ->andReturn(['applied' => true, 'rollback' => 'rollback.sqlite.gz']);
        $this->app->instance(RestoreService::class, $restore);

        $component = Livewire::test(Backups::class)->call('restoreFull', 'full_20261211_000000.tar.gz');

        $this->assertStringContainsString('还原完成', (string) $component->get('message'));
    }

    public function test_上传的数据库备份可直接还原(): void
    {
        [$target, $userId] = $this->prepareDatabaseFixtures();
        $backupBytes = (string) file_get_contents($this->tmpDir . '/backups/backup_fixture_20261211_000000.sqlite.gz');
        $upload = UploadedFile::fake()->createWithContent('from-another-pc.sqlite.gz', $backupBytes);

        $component = Livewire::test(Backups::class)
            ->set('restoreUpload', $upload)
            ->call('uploadAndRestore');

        $this->assertStringContainsString('已还原数据库', (string) $component->get('message'));
        $pdo = new PDO('sqlite:' . $target);
        $this->assertSame('FROM-BACKUP', $pdo->query('SELECT name FROM users WHERE id = ' . $userId)->fetchColumn());
    }

    /**
     * 用一致性快照生成「备份内容」和「当前库」两份带完整表结构的 SQLite 文件。
     * 二者仅目标行的名字不同，便于判断覆盖方向。
     *
     * @return array{0: string, 1: int} 当前库路径、用于断言的用户 ID
     */
    private function prepareDatabaseFixtures(): array
    {
        $user = User::factory()->create(['name' => 'FROM-BACKUP']);

        $backupRaw = app(BackupService::class)->snapshot('fixture_backup_');
        User::query()->whereKey($user->id)->update(['name' => 'BEFORE-RESTORE']);
        $liveRaw = app(BackupService::class)->snapshot('fixture_live_');

        $target = $this->tmpDir . '/app/database/database.sqlite';
        copy($liveRaw, $target);
        file_put_contents(
            $this->tmpDir . '/backups/backup_fixture_20261211_000000.sqlite.gz',
            gzencode((string) file_get_contents($backupRaw), 9)
        );
        @unlink($backupRaw);
        @unlink($liveRaw);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $target,
        ]);
        DB::purge('sqlite');

        return [$target, (int) $user->id];
    }

    private function assertConfirmCountAtLeast(string $html, int $min): void
    {
        $count = substr_count($html, 'wire:confirm=');
        $this->assertGreaterThanOrEqual($min, $count, '所有还原按钮都必须带 wire:confirm 二次确认');
    }

    private function deleteTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            if ($item->isDir()) {
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
