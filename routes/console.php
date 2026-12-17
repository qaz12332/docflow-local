<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(\Illuminate\Foundation\Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| 定时任务（v1.1.0 / B-01；v3.4.0 备份频率错开）
|--------------------------------------------------------------------------
| 生产由独立 scheduler 容器跑 `php artisan schedule:work` 守护
| （本机开发环境不常驻，直接用命令手动触发）。
|
| v3.4.0 两条独立调度、互不影响：
|   ① 每 backup.db_interval_hours 小时：轻量数据库备份（--database-only），
|      只做 快照 → gzip → 本地清理 → 云端数据库推送 → 云端清理，不生成全量包；
|   ② 每日 backup.daily_at：完整备份（数据库 + 自包含全量包），行为与旧版一致。
| withoutOverlapping：各自独立互斥，防止上一次未结束又触发下一次。
|
| Laravel 12 无 everyNMinutes()，用 cron() 表达式读取配置，保证频率可调；
| 配置非法时收敛到 [1, 24] 小时，24 小时退化为每天 00:00。
*/

$dbIntervalHours = max(1, min(24, (int) config('backup.db_interval_hours', 6)));
$dbCron = $dbIntervalHours >= 24
    ? '0 0 * * *'
    : sprintf('0 */%d * * *', $dbIntervalHours);

Schedule::command('app:backup --database-only')
    ->cron($dbCron)
    ->withoutOverlapping();

Schedule::command('app:backup')
    ->dailyAt((string) config('backup.daily_at', '03:00'))
    ->withoutOverlapping();
