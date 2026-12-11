<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\CompanySetting;
use App\Services\BackupService;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Settings extends Component
{
    use WithFileUploads;

    public ?CompanySetting $setting = null;

    public string $company_name = '';
    public string $brand_name = '';
    public ?string $tax_number = '';
    public ?string $address = '';
    public ?string $phone = '';
    public ?string $fax = '';
    public ?string $email = '';
    public ?string $bank_name = '';
    public ?string $bank_account = '';

    public bool $saved = false;

    /** @var array<int, array{file:string,size:int,time:int}> */
    public array $backups = [];
    public bool $backupDone = false;

    public $restoreUpload = null;
    public bool $restored = false;

    /** 在线云端备份令牌：仅输入态，保存后立即清空，绝不回显到浏览器。 */
    public string $github_token = '';
    public string $github_token_masked = '';
    public string $github_token_updated_at = '';
    public bool $backup_token_saved = false;

    protected function rules(): array
    {
        return [
            'company_name' => 'required|string|max:120',
            'brand_name'   => 'nullable|string|max:60',
            'tax_number'   => 'nullable|string|max:60',
            'address'      => 'nullable|string|max:255',
            'phone'        => 'nullable|string|max:60',
            'fax'          => 'nullable|string|max:60',
            'email'        => 'nullable|email|max:120',
            'bank_name'    => 'nullable|string|max:120',
            'bank_account' => 'nullable|string|max:60',
        ];
    }

    public function mount(): void
    {
        $this->setting = CompanySetting::find(1) ?? new CompanySetting();
        $this->company_name = (string) ($this->setting->company_name ?? '');
        $this->brand_name   = (string) ($this->setting->brand_name ?? '');
        $this->tax_number   = $this->setting->tax_number;
        $this->address      = $this->setting->address;
        $this->phone        = $this->setting->phone;
        $this->fax          = $this->setting->fax;
        $this->email        = $this->setting->email;
        $this->bank_name    = $this->setting->bank_name;
        $this->bank_account = $this->setting->bank_account;

        $this->refreshBackups();
        $this->refreshBackupTokenState();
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

    public function save(): void
    {
        $this->validate();

        CompanySetting::updateOrCreate(
            ['id' => 1],
            [
                'company_name' => $this->company_name,
                'brand_name'   => $this->brand_name ?: null,
                'tax_number'   => $this->tax_number ?: null,
                'address'      => $this->address ?: null,
                'phone'        => $this->phone ?: null,
                'fax'          => $this->fax ?: null,
                'email'        => $this->email ?: null,
                'bank_name'    => $this->bank_name ?: null,
                'bank_account' => $this->bank_account ?: null,
            ]
        );

        $this->saved = true;
        $this->dispatch('notify', message: '公司信息已保存');
    }

    /**
     * 立即备份本地数据库到 storage/backups/，并保留最近 20 份。
     *
     * v1.1.0：改用 VACUUM INTO 一致性快照（WAL 下 copy() 会漏 -wal 里未 checkpoint 的数据），
     * 逻辑委托 BackupService::snapshot()，并补 backup_succeeded / backup_failed 埋点。
     */
    public function createBackup(): void
    {
        $dir = storage_path('backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        try {
            $dest = app(BackupService::class)->snapshot();
            $this->pruneBackups();
            $this->refreshBackups();
            $this->backupDone = true;

            ActivityLogger::log(ActivityLog::ACTION_BACKUP_SUCCEEDED, 'backup', null, basename($dest), '设置页手动备份（本地）');
            $this->dispatch('notify', message: '备份已创建：' . basename($dest));
        } catch (\Throwable $e) {
            report($e);
            ActivityLogger::log(ActivityLog::ACTION_BACKUP_FAILED, 'backup', null, null, '设置页备份失败：' . $e->getMessage());
            $this->dispatch('notify', message: '备份失败：' . $e->getMessage(), type: 'error');
        }
    }

    /**
     * 下载指定备份文件（basename 防目录穿越）。
     */
    public function downloadBackup(string $file)
    {
        $file = basename($file);
        $path = storage_path('backups/'.$file);
        if (! is_file($path)) {
            abort(404);
        }

        return response()->download($path, $file);
    }

    /**
     * 删除指定备份文件（basename 防目录穿越）。
     */
    public function deleteBackup(string $file): void
    {
        $file = basename($file);
        $path = storage_path('backups/'.$file);
        if (is_file($path)) {
            unlink($path);
        }
        $this->refreshBackups();
        $this->dispatch('notify', message: '已删除备份：'.$file);
    }

    /**
     * 扫描备份目录，按时间倒序填充 $backups 列表。
     */
    protected function refreshBackups(): void
    {
        $dir = storage_path('backups');
        $this->backups = [];
        if (! is_dir($dir)) {
            return;
        }

        $items = [];
        foreach (scandir($dir) ?: [] as $f) {
            if (! str_ends_with($f, '.sqlite')) {
                continue;
            }
            $p = $dir.'/'.$f;
            if (! is_file($p)) {
                continue;
            }
            $items[] = ['file' => $f, 'size' => filesize($p), 'time' => filemtime($p)];
        }

        usort($items, fn ($a, $b) => $b['time'] <=> $a['time']);
        $this->backups = $items;
    }

    /**
     * 仅保留最近 20 份备份，超出删除最旧者。
     */
    protected function pruneBackups(): void
    {
        $dir = storage_path('backups');
        if (! is_dir($dir)) {
            return;
        }

        $paths = [];
        foreach (scandir($dir) ?: [] as $f) {
            if (! str_ends_with($f, '.sqlite')) {
                continue;
            }
            $p = $dir.'/'.$f;
            if (is_file($p)) {
                $paths[] = $p;
            }
        }

        usort($paths, fn ($a, $b) => filemtime($a) <=> filemtime($b)); // 最旧在前
        $max = 20;
        while (count($paths) > $max) {
            @unlink(array_shift($paths));
        }
    }

    /**
     * 从现有备份列表一键还原：先自动备份当前库（防误操作），再覆盖并清缓存。
     */
    public function restoreBackup(string $file): void
    {
        $file = basename($file);
        $src = storage_path('backups/' . $file);
        if (! is_file($src)) {
            $this->dispatch('notify', message: '备份文件不存在', type: 'error');

            return;
        }

        // 还原前校验备份文件有效性，避免用损坏/空的备份覆盖实时库导致数据丢失
        if (! $this->isValidSqlite($src)) {
            $this->dispatch('notify', message: '该备份文件无效，无法还原', type: 'error');

            return;
        }

        $db = config('database.connections.sqlite.database');
        $this->snapshotCurrent('restore_before_');
        copy($src, $db);
        $this->clearCaches();

        $this->refreshBackups();
        $this->restored = true;
        $this->dispatch('notify', message: '已从「' . $file . '」还原，请重启服务使数据完全生效', type: 'success');
    }

    /**
     * 上传外部备份文件还原（如从其他电脑拷贝来的 .sqlite）。
     */
    public function uploadBackup(): void
    {
        $this->validate([
            'restoreUpload' => 'required|file|extensions:sqlite|max:10240',
        ], [], ['restoreUpload' => '备份文件']);

        $tmp = $this->restoreUpload->getRealPath();
        if (! $this->isValidSqlite($tmp)) {
            $this->addError('restoreUpload', '该文件不是有效的 SQLite 数据库（需 .sqlite 备份文件）');

            return;
        }

        $db = config('database.connections.sqlite.database');
        $this->snapshotCurrent('restore_before_');
        copy($tmp, $db);
        $this->clearCaches();

        $this->restoreUpload = null;
        $this->refreshBackups();
        $this->restored = true;
        $this->dispatch('notify', message: '已用上传的备份还原，请重启服务使数据完全生效', type: 'success');
    }

    /**
     * 还原前对当前库做一次快照，命名 restore_before_*，保证误操作可回退。
     * v1.1.0：改走 VACUUM INTO（WAL 安全），不再 copy()。
     */
    protected function snapshotCurrent(string $prefix): void
    {
        try {
            app(BackupService::class)->snapshot($prefix);
        } catch (\Throwable $e) {
            // 还原前快照失败不阻塞还原主流程，只记录
            report($e);
        }
    }

    protected function clearCaches(): void
    {
        try {
            Artisan::call('cache:clear');
        } catch (\Throwable $e) {
        }
        try {
            Artisan::call('config:clear');
        } catch (\Throwable $e) {
        }
    }

    protected function isValidSqlite(string $path): bool
    {
        $h = fopen($path, 'rb');
        if (! $h) {
            return false;
        }
        $magic = fread($h, 16);
        fclose($h);

        return str_contains($magic, 'SQLite format 3');
    }

    public function render()
    {
        return view('livewire.settings', ['setting' => $this->setting]);
    }
}
