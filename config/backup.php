<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 备份专用配置（v1.1.0 / T04 使用）
    |--------------------------------------------------------------------------
    |
    | 本地保留份数：storage/backups/ 下最多保留的 .sqlite.gz 数量。
    | 远端保留份数：GitHub 备份仓库 backups/{path_prefix}/ 下最多保留的数量。
    | daily_at：Scheduler 每日「完整备份」（数据库 + 全量包）时间（routes/console.php 读取）。
    | db_interval_hours：v3.4.0 起轻量「仅数据库备份」间隔小时数（默认 6，即 00/06/12/18 点）。
    |   只跳过全量包生成/推送；数据库快照的 VACUUM INTO、gzip、保留策略、云端推送均照常执行。
    |   手动点「立即备份」与默认 app:backup 仍是完整备份，不受本项影响。
    |   取值范围 1~24（非法值收敛到该区间）；24 = 每天 00:00。
    |   注意：间隔小时数请避免与 BACKUP_DAILY_AT 的整点重合（默认间隔 6h = 00/06/12/18，
    |   每日备份 03:00，不冲突），否则两条调度同秒启动可能因快照文件名秒级时间戳碰撞
    |   导致一次备份失败。
    |
    */

    'keep_local' => (int) env('BACKUP_KEEP_LOCAL', 20),

    'keep_remote' => (int) env('BACKUP_KEEP_REMOTE', 30),

    'path_prefix' => env('BACKUP_PATH_PREFIX', 'uplating'),

    'daily_at' => env('BACKUP_DAILY_AT', '03:00'),

    'db_interval_hours' => (int) env('BACKUP_DB_INTERVAL_HOURS', 6),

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

    /*
    |--------------------------------------------------------------------------
    | 自包含全量包（双轨制的新轨道）
    |--------------------------------------------------------------------------
    |
    | full_dir：全量包 full_Ymd_His.tar.gz(.sha256) 的本地目录。留空时自动
    |   取 backup.dir/full —— 这样测试只覆盖 backup.dir 也不会写进真实 storage。
    | keep_full_local / keep_full_remote：全量包独立保留份数（按时间戳配对保留）。
    | use_system_tar：默认 false（纯 PHP ustar 实现，零扩展依赖）；仅当明确
    |   打开且系统 tar 可用时才尝试加速，当前实现保留该开关供未来扩展。
    |
    */

    'full_dir' => env('BACKUP_FULL_DIR'),

    'keep_full_local' => (int) env('BACKUP_KEEP_FULL_LOCAL', 20),

    'keep_full_remote' => (int) env('BACKUP_KEEP_FULL_REMOTE', 30),

    'use_system_tar' => (bool) env('BACKUP_USE_SYSTEM_TAR', false),

    /*
    |--------------------------------------------------------------------------
    | 全量包纳入路径（package 内相对路径 => 仓库内相对路径）
    |--------------------------------------------------------------------------
    |
    | 只纳入「系统代码以外」的数据；storage/fonts（25MB 字体缓存，可再生）、
    | 日志、node_modules、.git 均不纳入。键为包内路径，值为 base_path() 下的源路径。
    |
    */

    'include_paths' => [
        'app/.appkey' => 'storage/app/.appkey',
        'public/brand' => 'storage/app/public/brand',
        'public/customers' => 'storage/app/public/customers',
        'public/customer-files' => 'storage/app/public/customer-files',
        'public/product-files' => 'storage/app/public/product-files',
    ],

    'exclude_paths' => [
        '.DS_Store',
        'Thumbs.db',
        '.gitignore',
    ],

    /*
    |--------------------------------------------------------------------------
    | 还原写入根目录与安全白名单
    |--------------------------------------------------------------------------
    |
    | restore_storage_path 留空时用 storage_path()；测试可覆盖为临时目录，
    | 保证还原测试不碰真实工作区。restore_roots 是解包路径前缀白名单（唯一真源）。
    |
    */

    'restore_storage_path' => null,

    'rollback_dir' => null,

    'restore_roots' => [
        'database/database.sqlite',
        'app/.appkey',
        'public/brand',
        'public/customers',
        'public/customer-files',
        'public/product-files',
        'manifest.json',
        'config-snapshot.json',
    ],

];
