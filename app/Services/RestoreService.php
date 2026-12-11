<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use App\Support\BackupManifest;
use App\Support\TarPacker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 全量备份包还原服务。
 *
 * 不可变性防护（按执行顺序）：
 * 1) 整包 .sha256 校验；2) 解包路径白名单；3) manifest 逐条目 SHA256 校验；
 * 4) 默认 dry-run + 确认；5) 还原前自动 rollback 快照；6) 合并覆盖（不删目标额外文件）；
 * 7) 清 config/view/cache（不执行 route:cache），打印部署对照表，写还原日志。
 */
class RestoreService
{
    /** 包内允许的解压路径（唯一真源；config('backup.restore_roots') 可覆盖）。 */
    private const ALLOWED_ROOTS = [
        'database/database.sqlite',
        'app/.appkey',
        'public/brand',
        'public/customers',
        'public/customer-files',
        'manifest.json',
        'config-snapshot.json',
    ];

    private ?OutputInterface $output = null;

    public function __construct(private readonly BackupService $backupService)
    {
    }

    /**
     * 注入命令输出，用于打印部署对照表（非 CLI 场景为 null，只写日志）。
     */
    public function setOutput(?OutputInterface $output): void
    {
        $this->output = $output;
    }

    /**
     * 只校验，不改动任何业务数据。
     *
     * @return array<string, mixed> 含临时 stage 路径（调用方用 cleanup() 清理）
     */
    public function verify(string $package): array
    {
        $path = realpath($package);
        if ($path === false || ! is_file($path)) {
            throw new \RuntimeException('备份包不存在：' . $package);
        }

        $checksumPath = $path . '.sha256';
        if (! is_file($checksumPath)) {
            throw new \RuntimeException('备份包缺少伴随校验文件 .sha256，无法验证完整性');
        }
        $checksumRaw = file_get_contents($checksumPath);
        if ($checksumRaw === false) {
            throw new \RuntimeException('读取备份包校验文件失败');
        }
        $parts = preg_split('/\s+/', trim($checksumRaw)) ?: [];
        $expected = strtolower((string) ($parts[0] ?? ''));
        if (! preg_match('/^[0-9a-f]{64}$/', $expected)) {
            throw new \RuntimeException('备份包 .sha256 格式非法');
        }
        $actual = strtolower(BackupManifest::sha256File($path));
        if (! hash_equals($expected, $actual)) {
            throw new \RuntimeException('备份包 SHA256 校验失败：文件已损坏或被篡改');
        }

        $stage = sys_get_temp_dir() . '/uplating_restore_' . bin2hex(random_bytes(6));
        if (! @mkdir($stage, 0755, true) || ! is_dir($stage)) {
            throw new \RuntimeException('无法创建还原暂存目录：' . $stage);
        }

        try {
            $roots = (array) config('backup.restore_roots', self::ALLOWED_ROOTS);
            (new TarPacker())->unpack($path, $stage, $roots);

            $manifest = BackupManifest::read($stage);
            BackupManifest::verify($stage, $manifest);

            $entries = $manifest['entries'] ?? [];
            $paths = array_column($entries, 'path');
            $files = count(array_filter(
                $paths,
                static fn ($p) => is_string($p) && str_starts_with($p, 'public/')
            ));

            return [
                'package' => basename($path),
                'path' => $path,
                'sha256' => $actual,
                'created_at' => (string) ($manifest['created_at'] ?? ''),
                'source' => (array) ($manifest['source'] ?? []),
                'entries' => count($entries),
                'files' => $files,
                'database' => is_file($stage . '/database/database.sqlite'),
                'app_key' => is_file($stage . '/app/.appkey'),
                'config_snapshot' => is_file($stage . '/config-snapshot.json'),
                'stage' => $stage,
            ];
        } catch (\Throwable $e) {
            $this->cleanup($stage);

            throw $e;
        }
    }

    /**
     * 还原主入口：校验 → 确认钩子 → 回滚快照 → 覆盖 → 对照表 → 日志。
     *
     * @param  array<string, mixed>  $options  [dry_run, force, confirmed]
     * @return array<string, mixed>
     */
    public function restore(string $package, array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $force = (bool) ($options['force'] ?? false);
        $confirmed = (bool) ($options['confirmed'] ?? false);
        $stage = '';

        try {
            $summary = $this->verify($package);
            $stage = (string) $summary['stage'];

            if ($dryRun) {
                return array_merge($summary, [
                    'dry_run' => true,
                    'applied' => false,
                    'reason' => 'dry_run',
                ]);
            }

            // 服务层安全兜底：命令层必须确认或显式 --force，绝不静默覆盖。
            if (! $force && ! $confirmed) {
                return array_merge($summary, [
                    'dry_run' => false,
                    'applied' => false,
                    'reason' => 'awaiting_confirmation',
                ]);
            }

            $rollback = $this->preRestoreSnapshot();
            $this->applyDatabase($stage);
            $this->applyFiles($stage);
            $this->applyAppKey($stage);
            $this->clearRuntimeCaches();

            $configPath = $stage . '/config-snapshot.json';
            $this->printDeployChecklist($configPath);

            ActivityLogger::log(
                ActivityLog::ACTION_RESTORE_SUCCEEDED,
                'system',
                null,
                basename($package),
                '全量包还原成功；回滚点：' . $rollback . '；文件数：' . $summary['files']
            );

            return array_merge($summary, [
                'dry_run' => false,
                'applied' => true,
                'rollback' => $rollback,
            ]);
        } catch (\Throwable $e) {
            report($e);
            ActivityLogger::log(
                ActivityLog::ACTION_RESTORE_FAILED,
                'system',
                null,
                basename($package),
                $e->getMessage()
            );

            throw $e;
        } finally {
            if ($stage !== '') {
                $this->cleanup($stage);
            }
        }
    }

    /**
     * 清理临时 stage 目录（只删临时目录，绝不删回滚点/业务数据）。
     */
    public function cleanup(?string $dir): void
    {
        if ($dir === null || $dir === '' || ! is_dir($dir)) {
            return;
        }
        $real = realpath($dir);
        $tmpRoot = realpath(sys_get_temp_dir());
        // macOS 下 sys_get_temp_dir() 是 /var/folders/...，realpath 却是
        // /private/var/folders/...；必须「canonical 对 canonical」比较，否则守卫永久失效。
        if ($real === false || $tmpRoot === false) {
            return;
        }
        $tmpRoot = rtrim($tmpRoot, '/');
        if ($real === $tmpRoot || ! str_starts_with($real, $tmpRoot . '/')) {
            return; // 防御：只允许清理系统临时目录下的 stage，且不删临时根目录本身
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() && ! $item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($real);
    }

    /**
     * 还原前自动快照：restore_before_*.sqlite.gz → storage/backups/rollback/，长期保留。
     */
    private function preRestoreSnapshot(): string
    {
        $sqlite = $this->backupService->snapshot('restore_before_');
        $gz = $this->backupService->compress($sqlite);

        $rollbackDir = (string) (config('backup.rollback_dir') ?: '')
            ?: (string) config('backup.dir', storage_path('backups')) . '/rollback';
        if (! is_dir($rollbackDir) && ! @mkdir($rollbackDir, 0755, true) && ! is_dir($rollbackDir)) {
            throw new \RuntimeException('无法创建回滚快照目录：' . $rollbackDir);
        }

        $target = $rollbackDir . '/' . basename($gz);
        if (! @rename($gz, $target)) {
            if (! copy($gz, $target)) {
                throw new \RuntimeException('移动回滚快照失败：' . $gz);
            }
            @unlink($gz);
        }

        return $target;
    }

    /**
     * 数据库覆盖：先校验 SQLite 头，再原子替换目标文件。
     */
    private function applyDatabase(string $stageDir): void
    {
        $source = $stageDir . '/database/database.sqlite';
        if (! is_file($source)) {
            throw new \RuntimeException('备份包缺少数据库快照');
        }
        $header = file_get_contents($source, false, null, 0, 16);
        if ($header !== 'SQLite format 3' . "\0") {
            throw new \RuntimeException('备份包数据库不是有效的 SQLite 快照');
        }

        // 目标库取当前默认连接（可能与 'sqlite' 连接名不同），兜底到 sqlite 配置。
        $default = (string) config('database.default', 'sqlite');
        $target = (string) config("database.connections.{$default}.database", '');
        if ($target === '' || $target === ':memory:') {
            $target = (string) config('database.connections.sqlite.database', '');
        }
        if ($target === '' || $target === ':memory:') {
            throw new \RuntimeException('当前使用内存数据库，无法执行文件级还原');
        }
        $parent = dirname($target);
        if (! is_dir($parent) && ! @mkdir($parent, 0755, true) && ! is_dir($parent)) {
            throw new \RuntimeException('无法创建数据库目录：' . $parent);
        }

        // WAL 模式关键：旧连接持有目标库的 -wal/-shm。若直接覆盖主库文件，
        // 新连接打开时会回放旧 WAL 页，把刚写入的备份数据覆盖回还原前状态。
        // 因此先断开连接并清理 sidecar，再替换主库文件。
        $this->purgeDatabaseConnections();
        $this->removeJournalSidecars($target);

        $tmp = $target . '.restore-tmp';
        if (! copy($source, $tmp)) {
            throw new \RuntimeException('写入还原数据库失败');
        }
        if (! @rename($tmp, $target)) {
            @unlink($target);
            if (! @rename($tmp, $target)) {
                throw new \RuntimeException('替换还原数据库失败：' . $target);
            }
        }

        // 再清一次 sidecar（防御替换瞬间被重建），并重连到还原后的新库，
        // 使后续的 ActivityLogger::log(restore_succeeded) 写入正确的数据文件。
        $this->removeJournalSidecars($target);
        $this->purgeDatabaseConnections();
        DB::reconnect();
    }

    /**
     * 断开可能持有目标库文件句柄的连接（默认连接 + sqlite 连接）。
     */
    private function purgeDatabaseConnections(): void
    {
        $names = array_values(array_unique(array_filter([
            (string) config('database.default', 'sqlite'),
            'sqlite',
        ], static fn ($name) => $name !== '')));

        foreach ($names as $name) {
            DB::purge($name);
        }
    }

    /**
     * 删除 SQLite 的 WAL / SHM / rollback journal sidecar，避免旧页回放污染还原结果。
     */
    private function removeJournalSidecars(string $target): void
    {
        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            $sidecar = $target . $suffix;
            if (is_file($sidecar)) {
                @unlink($sidecar);
            }
        }
        clearstatcache(true, $target);
    }

    /**
     * 文件合并覆盖：只覆盖包内列出的文件，不删除目标目录里包外的其他文件。
     */
    private function applyFiles(string $stageDir): void
    {
        $manifest = BackupManifest::read($stageDir);
        $root = $this->storageAppPath();

        foreach ($manifest['entries'] ?? [] as $entry) {
            $rel = (string) ($entry['path'] ?? '');
            if (! str_starts_with($rel, 'public/')) {
                continue;
            }
            $inner = substr($rel, strlen('public/'));
            if ($inner === '' || preg_match('/(^|\/)((\.\.)|\.)(\/|$)/', $inner) === 1) {
                throw new \RuntimeException('清单包含非法文件路径，已拒绝：' . $rel);
            }

            $source = $stageDir . '/' . $rel;
            $target = $root . '/public/' . $inner;
            if (! is_file($source)) {
                throw new \RuntimeException('备份包缺少清单登记的文件：' . $rel);
            }
            $parent = dirname($target);
            if (! is_dir($parent) && ! @mkdir($parent, 0755, true) && ! is_dir($parent)) {
                throw new \RuntimeException('无法创建还原文件目录：' . $parent);
            }
            if (! copy($source, $target)) {
                throw new \RuntimeException('还原文件失败：' . $rel);
            }
        }
    }

    /**
     * APP_KEY 写回 storage/app/.appkey（与 entrypoint 优先级兼容）。
     */
    private function applyAppKey(string $stageDir): void
    {
        $source = $stageDir . '/app/.appkey';
        if (! is_file($source)) {
            throw new \RuntimeException('备份包缺少 app/.appkey，无法恢复应用密钥');
        }
        $root = $this->storageAppPath();
        if (! is_dir($root) && ! @mkdir($root, 0755, true) && ! is_dir($root)) {
            throw new \RuntimeException('无法创建应用存储目录：' . $root);
        }
        if (! copy($source, $root . '/.appkey')) {
            throw new \RuntimeException('写回 .appkey 失败');
        }
    }

    /**
     * 清 config/view/cache（不执行 route:cache，避免 Livewire APP_KEY 前缀坑）。
     */
    private function clearRuntimeCaches(): void
    {
        \Illuminate\Support\Facades\Artisan::call('config:clear');
        \Illuminate\Support\Facades\Artisan::call('view:clear');
        \Illuminate\Support\Facades\Artisan::call('cache:clear');
    }

    /**
     * 打印需人工核对的部署项（不自动改写 .env —— 该文件在卷外，容器无权覆盖）。
     */
    private function printDeployChecklist(string $configSnapshot): void
    {
        if (! is_file($configSnapshot)) {
            return;
        }
        $raw = file_get_contents($configSnapshot);
        if ($raw === false) {
            return;
        }
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return;
        }

        $lines = ['部署配置对照（敏感项已脱敏；请人工核对新环境 .env，本工具不改写 .env）：'];
        foreach ((array) ($data['values'] ?? []) as $key => $value) {
            $lines[] = '  ' . $key . ' = ' . (string) $value;
        }
        $lines[] = '部署常量：';
        foreach ((array) ($data['deploy_constants'] ?? []) as $key => $value) {
            $lines[] = '  ' . $key . ' = ' . (string) $value;
        }
        $lines[] = 'APP_KEY 来源：' . (string) ($data['app_key_source'] ?? 'storage/app/.appkey');

        $text = implode("\n", $lines);
        if ($this->output !== null) {
            $this->output->writeln($text);
        } else {
            Log::info($text);
        }
    }

    private function storageAppPath(): string
    {
        $configured = config('backup.restore_storage_path');

        return is_string($configured) && $configured !== ''
            ? rtrim($configured, '/')
            : rtrim(storage_path('app'), '/');
    }
}
