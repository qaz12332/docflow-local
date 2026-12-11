<?php

namespace App\Livewire;

use App\Services\BackupService;
use App\Services\RestoreService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Backups extends Component
{
    public bool $running = false;

    public string $message = '';

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);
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
            try {
                Artisan::call('view:clear');
                Artisan::call('cache:clear');
            } catch (\Throwable $e) {
                report($e);
            }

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
            (string) config('backup.dir', storage_path('backups')) . '/' . $name,
            $this->fullDir() . '/' . $name,
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function fullDir(): string
    {
        $configured = config('backup.full_dir');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return (string) config('backup.dir', storage_path('backups')) . '/full';
    }
}
