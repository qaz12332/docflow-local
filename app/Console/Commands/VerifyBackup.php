<?php

namespace App\Console\Commands;

use App\Services\RestoreService;
use Illuminate\Console\Command;

/**
 * 全量备份包校验命令（P1-3 验收工具）：只校验整包 SHA256 + manifest 条目，不改动数据。
 */
class VerifyBackup extends Command
{
    protected $signature = 'app:backup:verify {file}';

    protected $description = '校验全量备份包完整性（.sha256 + manifest 逐条目），不改动任何数据';

    public function handle(RestoreService $service): int
    {
        $file = (string) $this->argument('file');

        try {
            $summary = $service->verify($file);
            $service->cleanup((string) $summary['stage']);

            $this->info('备份包校验通过：' . (string) ($summary['package'] ?? ''));
            $this->line('SHA256：' . (string) ($summary['sha256'] ?? ''));
            $this->line('打包时间：' . (string) ($summary['created_at'] ?? '—'));
            $this->line('清单条目：' . (int) ($summary['entries'] ?? 0)
                . '；客户文件：' . (int) ($summary['files'] ?? 0));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('备份包校验失败：' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
