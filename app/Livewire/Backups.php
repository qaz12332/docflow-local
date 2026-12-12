<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Services\BackupService;
use App\Services\RestoreService;
use App\Support\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Backups extends Component
{
    use WithFileUploads;

    public bool $running = false;

    public string $message = '';

    /** 从本机上传的备份包：.tar.gz / .sqlite / .sqlite.gz。 */
    public $restoreUpload = null;

    /** 在线云端备份令牌：仅输入态，保存后立即清空，绝不回显到浏览器。 */
    public string $github_token = '';
    public string $github_token_masked = '';
    public string $github_token_updated_at = '';
    public bool $backup_token_saved = false;

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);
        $this->refreshBackupTokenState();
    }

    /**
     * 立即备份（B-02）：走与 Scheduler 完全相同的 app:backup 命令，保证行为一致。
     */
    public function runNow(): void
    {
        $this->running = true;

        try {
            $exit = Artisan::call('app:backup', ['--manual' => true]);
            $output = trim((string) Artisan::output());

            $this->message = $exit === 0
                ? ($output !== '' ? $output : '备份完成')
                : '备份失败：' . ($output !== '' ? $output : '未知错误');
            session()->flash('notify', $this->message);
        } catch (\Throwable $e) {
            $this->message = '备份失败：' . $e->getMessage();
            session()->flash('notify', $this->message);
        } finally {
            $this->running = false;
        }
    }

    /**
     * 下载本地备份（数据库单文件包或全量包，basename 防目录穿越）。
     */
    public function downloadBackup(string $file)
    {
        $path = $this->resolveLocalFile($file);
        if ($path === null) {
            abort(404);
        }

        return response()->download($path, basename($file));
    }

    /**
     * 下载全量包伴随校验文件（.sha256），便于客户先校验再还原。
     */
    public function downloadChecksum(string $file)
    {
        $name = basename($file);
        if (! str_ends_with($name, '.tar.gz.sha256')) {
            abort(404);
        }
        $path = $this->fullDir() . '/' . $name;
        if (! is_file($path)) {
            abort(404);
        }

        return response()->download($path, $name);
    }

    /**
     * 还原全量包：完整复用 RestoreService 的安全链路（整包 SHA256 → 白名单解包 →
     * manifest 逐条目校验 → 确认钩子 → 还原前回滚点 → 合并覆盖 → 清缓存 → 写日志）。
     *
     * 页面已用 wire:confirm 做二次确认；服务层仍显式传 confirmed=true，
     * 绝不使用 force 绕过任何校验。
     */
    public function restoreFull(string $file): void
    {
        $name = basename($file);
        if ($name !== $file || $name === '' || str_contains($name, '..') || ! str_ends_with($name, '.tar.gz')) {
            $this->message = '还原失败：非法的备份包文件名';
            session()->flash('notify', $this->message);

            return;
        }

        $path = $this->fullDir() . '/' . $name;
        if (! is_file($path)) {
            $this->message = '还原失败：备份包不存在：' . $name;
            session()->flash('notify', $this->message);

            return;
        }

        try {
            /** @var RestoreService $restore */
            $restore = app(RestoreService::class);

            // 先只读校验（verify 内含整包 SHA256 + manifest 校验），预览阶段的临时
            // 解包目录含 APP_KEY 副本，必须在真正还原前清理。
            $summary = $restore->verify($path);
            $stage = (string) ($summary['stage'] ?? '');
            if ($stage !== '') {
                $restore->cleanup($stage);
            }

            $result = $restore->restore($path, ['confirmed' => true]);
            if (empty($result['applied'])) {
                $this->message = '还原未执行：' . (string) ($result['reason'] ?? '未确认');
                session()->flash('notify', $this->message);

                return;
            }

            // RestoreService 内部已清 config/view/cache；这里再做一次兜底，确保页面即时生效。
            $this->clearRuntimeCaches();

            $rollback = (string) ($result['rollback'] ?? '');
            $this->message = '还原完成：' . $name . ($rollback !== '' ? '；回滚点：' . $rollback : '');
            $this->dispatch('notify', message: $this->message, type: 'success');
            session()->flash('notify', $this->message);
        } catch (\Throwable $e) {
            report($e);
            $this->message = '还原失败：' . $e->getMessage();
            $this->dispatch('notify', message: $this->message, type: 'error');
            session()->flash('notify', $this->message);
        }
    }

    /**
     * 安全还原单个数据库快照（.sqlite / .sqlite.gz）。
     *
     * 顺序不可调换：文件名白名单 → SQLite 魔数校验 → 先做回滚点 → 才覆盖数据库。
     * 回滚点创建失败立即中止，绝不允许「没有回滚点的覆盖」。
     */
    public function restoreDatabase(string $file): void
    {
        $name = basename($file);
        if ($this->backupKind($name) !== 'database' || $name !== $file) {
            $this->failRestore('还原失败：非法的数据库备份文件名');
            return;
        }

        $path = $this->backupDir() . '/' . $name;
        if (! is_file($path)) {
            $this->failRestore('还原失败：备份文件不存在：' . $name);
            return;
        }

        $staged = '';
        try {
            // 1) 先把备份内容落到临时文件并严格校验 SQLite 头（不能只看扩展名）。
            $staged = $this->stageSqlite($path);

            // 2) 覆盖前先生成回滚点；任何异常都直接中止，不触碰当前库。
            $rollback = $this->createRollbackPoint();

            // 3) 断开连接、清理 WAL sidecar 后原子替换，避免旧 WAL 回放覆盖新库。
            $target = $this->databaseTarget();
            $this->purgeDatabaseConnections();
            $this->removeJournalSidecars($target);

            $tmp = $target . '.restore-tmp';
            if (! copy($staged, $tmp)) {
                throw new \RuntimeException('写入还原数据库失败');
            }
            if (! @rename($tmp, $target)) {
                @unlink($target);
                if (! @rename($tmp, $target)) {
                    throw new \RuntimeException('替换还原数据库失败：' . $target);
                }
            }
            $this->removeJournalSidecars($target);
            $this->purgeDatabaseConnections();
            DB::reconnect();

            $this->clearRuntimeCaches();
            ActivityLogger::log(
                ActivityLog::ACTION_RESTORE_SUCCEEDED,
                'backup',
                null,
                $name,
                '数据库备份还原完成；回滚点：' . $rollback
            );

            $this->message = '已还原数据库：' . $name . '；回滚点：' . $rollback;
            $this->dispatch('notify', message: $this->message, type: 'success');
            session()->flash('notify', $this->message);
        } catch (\Throwable $e) {
            report($e);
            $this->failRestore('还原失败：' . $e->getMessage());
        } finally {
            if ($staged !== '' && is_file($staged)) {
                @unlink($staged);
            }
        }
    }

    /**
     * 从本机上传备份包并还原：全量包走 RestoreService，数据库包走 restoreDatabase。
     *
     * 上传文件先落到受控目录并改成安全文件名，绝不把用户文件名直接拼进还原链路。
     */
    public function uploadAndRestore(): void
    {
        $this->validate([
            'restoreUpload' => 'required|file',
        ], [], ['restoreUpload' => '备份包']);

        /** @var UploadedFile $upload */
        $upload = $this->restoreUpload;
        $original = $upload->getClientOriginalName();
        $kind = $this->backupKind($original);
        if ($kind === null) {
            $this->addError('restoreUpload', '仅支持 .tar.gz 全量包、.sqlite / .sqlite.gz 数据库备份');
            return;
        }

        $suffix = str_ends_with($original, '.tar.gz') ? '.tar.gz'
            : (str_ends_with($original, '.sqlite.gz') ? '.sqlite.gz' : '.sqlite');
        $dir = $kind === 'full' ? $this->fullDir() : $this->backupDir();
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $this->addError('restoreUpload', '无法创建备份存放目录，请检查目录权限');
            return;
        }

        $name = 'uploaded_' . now()->format('Ymd_His') . '_' . bin2hex(random_bytes(4)) . $suffix;
        $target = $dir . '/' . $name;
        if (! copy((string) $upload->getRealPath(), $target)) {
            $this->addError('restoreUpload', '保存上传的备份包失败');
            return;
        }

        // RestoreService::verify 要求包旁有 .sha256。多数从别的电脑拷来的包不带校验文件，
        // 这里按「实际上传字节」生成伴随值，让 SHA256 → 解包白名单 → manifest 校验链完整。
        // 注意：这只能保证上传过程没有损坏，不等于备份来源可信。
        if ($kind === 'full' && ! is_file($target . '.sha256')) {
            $hash = hash_file('sha256', $target);
            if ($hash === false || file_put_contents($target . '.sha256', $hash . '  ' . $name . "\n") === false) {
                @unlink($target);
                $this->addError('restoreUpload', '生成备份包校验文件失败');
                return;
            }
        }

        $this->restoreUpload = null;
        if ($kind === 'full') {
            $this->restoreFull($name);
        } else {
            $this->restoreDatabase($name);
        }
    }

    /**
     * 保存云端备份令牌：格式校验 → 加密落盘（storage/app，挂载卷内）→ 立即生效。
     * 不联网验证，避免保存卡住；明文不入日志、不写 .env、不回显。
     */
    public function saveBackupToken(): void
    {
        $token = trim($this->github_token);
        if (strlen($token) < 40 || strlen($token) > 255 || ! str_starts_with($token, 'github_pat_')) {
            $this->addError('github_token', '令牌格式不正确：需以 github_pat_ 开头，长度 40～255 位');

            return;
        }

        try {
            BackupService::storeToken($token);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', message: '令牌保存失败，请检查 storage 目录写入权限', type: 'error');

            return;
        }

        // 关键：清空输入态，避免 Livewire 快照 / 重渲染把明文带回浏览器
        $this->github_token = '';
        $this->resetErrorBag('github_token');
        $this->refreshBackupTokenState();
        $this->backup_token_saved = true;
        $this->dispatch('notify', message: '云端备份令牌已保存并加密存储');
    }

    /**
     * 清除在线令牌：删除密文文件，后续自动回退到环境变量 BACKUP_GITHUB_TOKEN。
     */
    public function clearBackupToken(): void
    {
        try {
            BackupService::clearStoredToken();
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', message: '令牌清除失败，请检查 storage 目录权限', type: 'error');

            return;
        }

        $this->github_token = '';
        $this->resetErrorBag('github_token');
        $this->refreshBackupTokenState();
        $this->backup_token_saved = false;
        $this->dispatch('notify', message: '已清除云端令牌，将回退到环境变量配置');
    }

    /**
     * 只刷新脱敏尾号与更新时间，任何情况下都不把明文载入组件状态。
     */
    protected function refreshBackupTokenState(): void
    {
        $this->github_token_masked = BackupService::maskedStoredToken();
        $timestamp = BackupService::storedTokenUpdatedAt();
        $this->github_token_updated_at = $timestamp === null ? '' : date('Y-m-d H:i:s', $timestamp);
    }

    public function render(): View
    {
        $service = app(BackupService::class);
        $local = $service->listLocal();

        return view('livewire.backups.index', [
            'local' => $local,
            'status' => $service->lastStatus(),
            'hasFull' => collect($local)->contains(
                static fn (array $item): bool => ($item['type'] ?? '') === 'full'
            ),
        ]);
    }

    /**
     * 在旧目录与全量目录中定位文件，绝不拼接用户传入的路径分隔符。
     */
    private function resolveLocalFile(string $file): ?string
    {
        $name = basename($file);
        if ($name !== $file || $name === '' || str_contains($name, '..')) {
            return null;
        }

        $candidates = [
            $this->backupDir() . '/' . $name,
            $this->fullDir() . '/' . $name,
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function backupDir(): string
    {
        return (string) config('backup.dir', storage_path('backups'));
    }

    private function fullDir(): string
    {
        $configured = config('backup.full_dir');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return $this->backupDir() . '/full';
    }

    /**
     * 白名单识别备份类型；返回 null 表示文件名非法（含路径穿越）。
     */
    private function backupKind(string $file): ?string
    {
        $name = basename($file);
        if ($name !== $file || $name === '' || str_contains($name, '..')) {
            return null;
        }
        if (str_ends_with($name, '.tar.gz')) {
            return 'full';
        }
        if (str_ends_with($name, '.sqlite.gz') || str_ends_with($name, '.sqlite')) {
            return 'database';
        }

        return null;
    }

    /**
     * 把候选备份解压/复制到临时文件并严格校验 SQLite 文件头。
     * 返回临时文件路径，由调用方在 finally 中删除。
     *
     * @throws \RuntimeException 文件无效或无法读取
     */
    private function stageSqlite(string $path): string
    {
        $tmp = sys_get_temp_dir() . '/uplating_restore_db_' . bin2hex(random_bytes(6));

        if (str_ends_with($path, '.gz')) {
            $in = @gzopen($path, 'rb');
            if ($in === false) {
                throw new \RuntimeException('无法打开 gzip 备份文件');
            }
            $out = @fopen($tmp, 'wb');
            if ($out === false) {
                gzclose($in);
                throw new \RuntimeException('无法创建临时校验文件');
            }
            while (! gzeof($in)) {
                $chunk = gzread($in, 8192);
                if ($chunk === false || fwrite($out, $chunk) === false) {
                    gzclose($in);
                    fclose($out);
                    @unlink($tmp);
                    throw new \RuntimeException('解压数据库备份失败');
                }
            }
            gzclose($in);
            fclose($out);
        } elseif (! copy($path, $tmp)) {
            throw new \RuntimeException('复制数据库备份失败');
        }

        $header = file_get_contents($tmp, false, null, 0, 16);
        if ($header !== 'SQLite format 3' . "\0") {
            @unlink($tmp);
            throw new \RuntimeException('备份文件不是有效的 SQLite 数据库');
        }

        return $tmp;
    }

    /**
     * 还原前回滚点：VACUUM INTO 快照 → gzip → 移入 rollback/ 长期保留。
     * 与 RestoreService::preRestoreSnapshot 同一策略，失败时抛异常中止还原。
     */
    private function createRollbackPoint(): string
    {
        /** @var BackupService $backup */
        $backup = app(BackupService::class);
        $sqlite = $backup->snapshot('restore_before_');
        $gz = $backup->compress($sqlite);

        $rollbackDir = (string) (config('backup.rollback_dir') ?: '')
            ?: $this->backupDir() . '/rollback';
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
     * 当前默认连接的数据库文件；内存库无法做文件级还原。
     */
    private function databaseTarget(): string
    {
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

        return $target;
    }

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

    private function clearRuntimeCaches(): void
    {
        try {
            Artisan::call('view:clear');
            Artisan::call('cache:clear');
            Artisan::call('config:clear');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function failRestore(string $message): void
    {
        $this->message = $message;
        $this->dispatch('notify', message: $message, type: 'error');
        session()->flash('notify', $message);
    }
}
