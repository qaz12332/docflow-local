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
     * 下载本地备份（basename 防目录穿越）。
     */
    public function downloadBackup(string $file)
    {
        $file = basename($file);
        $path = config('backup.dir', storage_path('backups')) . '/' . $file;
        if (! is_file($path)) {
            abort(404);
        }

        return response()->download($path, $file);
    }

    public function render(): View
    {
        $service = app(BackupService::class);

        return view('livewire.backups.index', [
            'local' => $service->listLocal(),
            'status' => $service->lastStatus(),
        ]);
    }
}
