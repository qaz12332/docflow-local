<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

/**
 * 数据库备份命令（B-01）。
 *
 * 触发方式：① Scheduler 每日 03:00（routes/console.php）；② 备份管理页「立即备份」→ Artisan::call。
 * 成功/失败日志由 BackupService::run() 内部统一写入 activity_logs。
 */
class BackupDatabase extends Command
{
    protected $signature = 'app:backup {--manual}';

    protected $description = '执行数据库备份：VACUUM INTO 快照 → gzip → 本地保留 → 推 GitHub';

    public function handle(BackupService $service): int
    {
        $manual = (bool) $this->option('manual');

        try {
            $result = $service->run($manual);

            $this->info('备份完成：' . ($result['local'] ?? '?'));
            $this->info('本地保留清理：' . $result['pruned_local'] . ' 份');
            $this->info(
                $result['remote'] === 'skipped'
                    ? 'GitHub：skipped（未配置 BACKUP_GITHUB_TOKEN）'
                    : 'GitHub：' . $result['remote']
            );

            return self::SUCCESS;
        } catch (\Throwable $e) {
            // BackupService::run() 内部已 report() + 写 backup_failed 日志，这里只负责退出码
            $this->error('备份失败：' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
