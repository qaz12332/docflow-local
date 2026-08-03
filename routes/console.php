<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(\Illuminate\Foundation\Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| 定时任务（v1.1.0 / B-01）
|--------------------------------------------------------------------------
| 每日按 config/backup.daily_at 自动备份；生产由 T05 的独立 scheduler 容器
| 跑 `php artisan schedule:work` 守护（本机开发环境不常驻，直接用命令手动触发）。
| withoutOverlapping：防止上一次备份未结束又触发下一次。
|
*/

Schedule::command('app:backup')
    ->dailyAt((string) config('backup.daily_at', '03:00'))
    ->withoutOverlapping();
