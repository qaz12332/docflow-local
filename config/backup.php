<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 备份专用配置（v1.1.0 / T04 使用）
    |--------------------------------------------------------------------------
    |
    | 本地保留份数：storage/backups/ 下最多保留的 .sqlite.gz 数量。
    | 远端保留份数：GitHub 备份仓库 backups/{path_prefix}/ 下最多保留的数量。
    | daily_at：Scheduler 每日自动备份时间（routes/console.php 读取）。
    |
    */

    'keep_local' => (int) env('BACKUP_KEEP_LOCAL', 20),

    'keep_remote' => (int) env('BACKUP_KEEP_REMOTE', 30),

    'path_prefix' => env('BACKUP_PATH_PREFIX', 'uplating'),

    'daily_at' => env('BACKUP_DAILY_AT', '03:00'),

    'enabled' => (bool) env('BACKUP_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | 本地备份目录
    |--------------------------------------------------------------------------
    |
    | 默认 storage/backups（已在 .gitignore）。测试里可覆盖为临时目录，
    | 避免单测把文件写进真实工作区。
    |
    */

    'dir' => storage_path('backups'),

];
