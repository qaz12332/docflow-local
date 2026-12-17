<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

/**
 * 数据库备份命令（B-01）+ 全量包输出增强。
 *
 * 触发方式：① Scheduler 每 db_interval_hours 小时轻量备份（--database-only）；
 * ② Scheduler 每日 03:00 完整备份；③ 备份管理页「立即备份」→ Artisan::call（始终完整）。
 * 成功/失败日志由 BackupService::run() 内部统一写入 activity_logs。
 */
class BackupDatabase extends Command
{
    protected $signature = 'app:backup {--manual} {--database-only}';

    protected $description = '执行数据库备份：VACUUM INTO 快照 → gzip → 本地保留 → 推 GitHub（默认另生成自包含全量包；--database-only 跳过全量包）';

    public function handle(BackupService $service): int
    {
        $manual = (bool) $this->option('manual');
        // v3.4.0：轻量模式只影响全量包链路；手动/默认调用保持原样（两份都做）。
        $withFull = ! (bool) $this->option('database-only');

        try {
            $result = $service->run($manual, $withFull);

            $this->info('本地数据库备份：' . ($result['local'] ?? '?'));

            if ($withFull) {
                $this->line('自包含全量包：' . ($result['full'] ?? '未生成')
                    . (! empty($result['full_checksum']) ? '（校验文件：' . $result['full_checksum'] . '）' : ''));
                $this->line('本地保留清理：数据库 ' . (int) ($result['pruned_local'] ?? 0)
                    . ' 份 / 全量包 ' . (int) ($result['pruned_full'] ?? 0) . ' 份');
            } else {
                $this->line('自包含全量包：skipped（轻量模式：--database-only）');
                $this->line('本地保留清理：数据库 ' . (int) ($result['pruned_local'] ?? 0)
                    . ' 份（轻量模式：全量包未处理）');
            }

            $remote = (string) ($result['remote'] ?? 'skipped');
            $this->line($remote === 'skipped'
                ? 'GitHub 云端（数据库）：skipped（未配置 BACKUP_GITHUB_TOKEN）'
                : 'GitHub 云端（数据库）：' . $remote . ' → backups/'
                    . (string) config('backup.path_prefix', 'uplating') . '/');

            $fullRemote = (string) ($result['full_remote'] ?? 'skipped');
            $this->line(! $withFull
                ? 'GitHub 云端（全量包）：skipped（轻量模式：--database-only）'
                : ($fullRemote === 'skipped'
                    ? 'GitHub 云端（全量包）：skipped（未配置 BACKUP_GITHUB_TOKEN）'
                    : 'GitHub 云端（全量包）：' . $fullRemote . ' → backups/'
                        . (string) config('backup.path_prefix', 'uplating') . '/full/'));

            if ($withFull) {
                if ($remote !== 'skipped' && $fullRemote !== 'skipped') {
                    $this->line('远端保留清理：数据库 ' . (int) ($result['pruned_remote'] ?? 0)
                        . ' 份 / 全量包 ' . (int) ($result['pruned_full_remote'] ?? 0) . ' 份');
                }
            } elseif ($remote !== 'skipped') {
                $this->line('远端保留清理：数据库 ' . (int) ($result['pruned_remote'] ?? 0)
                    . ' 份（轻量模式：全量包未处理）');
            }

            // 删除旧云端备份失败只降级为警告：备份本身成功，但要给出明确提示。
            foreach ((array) ($result['warnings'] ?? []) as $warning) {
                $this->warn('警告：' . (string) $warning);
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            // BackupService::run() 内部已 report() + 写 backup_failed 日志，这里只负责退出码与分列提示
            $message = $e->getMessage();
            $this->error('备份失败：' . $message);

            $partial = $service->lastResult();
            if (! empty($partial['local'])) {
                $fullHint = ($partial['with_full'] ?? true) === false
                    ? '轻量模式，未生成全量包'
                    : '本地全量包：' . ($partial['full'] ?? '未生成');
                $this->warn('本地数据库备份已成功：' . $partial['local']
                    . '；' . $fullHint
                    . '。仅云端推送/后续步骤失败，请勿误判为整个备份失败。');
            }
            if (str_contains($message, '401') || str_contains($message, '令牌失效')) {
                $this->error('云端告警：GitHub 令牌失效，请在 .env 更新 BACKUP_GITHUB_TOKEN 后重试。');
            } elseif (str_contains($message, '403')) {
                $this->error('云端告警：GitHub 令牌权限不足或触发限流，请检查仓库写权限。');
            }

            return self::FAILURE;
        }
    }
}
