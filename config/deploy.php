<?php

/*
|--------------------------------------------------------------------------
| 部署配置快照契约（备份功能修复 / P1-2）
|--------------------------------------------------------------------------
|
| 现场 .env 位于 storage 卷之外（宿主 /volume1/docker/uplating/），容器内
| 只以环境变量形式注入，读文件会读到镜像构建期的旧值。因此配置快照只从
| 运行时 config()/env() 取值，绝不读 .env 文件。
|
| snapshot_keys：允许进入 config-snapshot.json 的非敏感环境变量名。
| secret_keys  ：绝不写明文（统一 REDACTED）；APP_KEY 单独走 .appkey 文件。
| deploy_constants：compose 固定值，仅记录供还原时人工核对，不自动改写。
|
*/

return [

    'snapshot_keys' => [
        'APP_ENV',
        'APP_DEBUG',
        'APP_URL',
        'APP_TIMEZONE',
        'APP_LOCALE',
        'APP_PORT',
        'STORAGE_DATA_PATH',
        'IMAGE',
        'DB_CONNECTION',
        'DB_DATABASE',
        'DB_JOURNAL_MODE',
        'DB_BUSY_TIMEOUT',
        'DB_SYNCHRONOUS',
        'FILESYSTEM_DISK',
        'SESSION_DRIVER',
        'SESSION_SECURE_COOKIE',
        'TRUSTED_PROXIES',
        'BACKUP_KEEP_LOCAL',
        'BACKUP_KEEP_REMOTE',
        'BACKUP_PATH_PREFIX',
        'BACKUP_DAILY_AT',
    ],

    'secret_keys' => [
        'APP_KEY',
        'ADMIN_PASSWORD',
        'BACKUP_GITHUB_TOKEN',
        'MAIL_PASSWORD',
        'DB_PASSWORD',
        'CF_TUNNEL_TOKEN',
        'TUNNEL_TOKEN',
        'AWS_SECRET_ACCESS_KEY',
    ],

    'deploy_constants' => [
        'container_app' => 'uplating-app',
        'container_scheduler' => 'uplating-scheduler',
        'published_port' => '8080:80',
        'pull_policy' => 'never',
        'image_ref' => 'ghcr.io/qaz12332/docflow-local:latest',
        'volume_map' => './data/storage:/var/www/html/storage',
    ],

];
