<?php

namespace App\Console\Commands;

use App\Services\RestoreService;
use Illuminate\Console\Command;

/**
 * 全量备份还原命令（P0-3）。
 *
 * 默认只出摘要并请求确认；--dry-run 只预览；--force 跳过交互确认。
 * 还原前由 RestoreService 自动生成 rollback 快照。
 */
class RestoreBackup extends Command
{
    protected $signature = 'app:backup:restore {file} {--force} {--dry-run}';

    protected $description = '还原全量备份包：校验→解包→回滚点→覆盖数据库/文件/密钥→打印部署对照表';

    public function handle(RestoreService $service): int
    {
        $service->setOutput($this->output);
        $file = (string) $this->argument('file');

        try {
            $summary = $service->verify($file);
            $this->printSummary($summary);

            if ($this->option('dry-run')) {
                $service->cleanup((string) $summary['stage']);
                $this->warn('仅预览（--dry-run）：未改动任何数据。');

                return self::SUCCESS;
            }

            if (! $this->option('force') && ! $this->confirm('确认用该备份包覆盖当前数据库与文件？[y/N]', false)) {
                $service->cleanup((string) $summary['stage']);
                $this->warn('已取消还原，未改动任何数据。');

                return self::SUCCESS;
            }

            // restore() 内部会重新校验并自建 stage；先清理预览阶段的临时目录。
            $service->cleanup((string) $summary['stage']);
            $result = $service->restore($file, ['force' => true]);

            $this->info('还原完成。');
            $this->info('回滚快照：' . (string) ($result['rollback'] ?? ''));
            $this->info('已覆盖文件：' . (int) ($result['files'] ?? 0) . ' 个；数据库：'
                . ((bool) ($result['database'] ?? false) ? '已覆盖' : '缺失'));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            // RestoreService 内部已 report() + 写 restore_failed 日志，这里只负责退出码
            $this->error('还原失败：' . $e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function printSummary(array $summary): void
    {
        $this->info('备份包：' . (string) ($summary['package'] ?? ''));
        $this->info('SHA256：' . (string) ($summary['sha256'] ?? ''));
        $this->line('打包时间：' . (string) ($summary['created_at'] ?? '—'));
        $this->line('来源环境：' . (string) ($summary['source']['app_env'] ?? '—')
            . ' / ' . (string) ($summary['source']['app_url'] ?? '—'));
        $this->line('表数：' . (int) ($summary['source']['db_table_count'] ?? 0)
            . '；数据库快照：' . ((bool) ($summary['database'] ?? false) ? '有' : '无')
            . '；APP_KEY：' . ((bool) ($summary['app_key'] ?? false) ? '有' : '无'));
        $this->line('客户文件：' . (int) ($summary['files'] ?? 0) . ' 个；清单条目：'
            . (int) ($summary['entries'] ?? 0) . '；校验：通过');
    }
}
