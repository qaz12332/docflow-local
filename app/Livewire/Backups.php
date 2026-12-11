<?php

namespace App\Livewire;

use App\Services\BackupService;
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

    public function render(): View
    {
        $service = app(BackupService::class);

        return view('livewire.backups.index', [
            'local' => $service->listLocal(),
            'status' => $service->lastStatus(),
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
