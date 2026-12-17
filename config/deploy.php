<?php

/*
|--------------------------------------------------------------------------
| 部署配置快照契约（备份功能修复 / P1-2）
|--------------------------------------------------------------------------
|
| 现场 .env 位于 storage 卷之外（宿主共享文件夹内，例如 /volume1/docker/docflow/），容器内
| 只以环境变量形式注入，读文件会读到镜像构建期的旧值。因此配置快照只从
| 运行时 config()/env() 取值，绝不读 .env 文件。
|
| snapshot_keys：允许进入 config-snapshot.json 的非敏感环境变量名。
| secret_keys  ：绝不写明文（统一 REDACTED）；APP_KEY 单独走 .appkey 文件。
| deploy_constants：compose 固定值，仅记录供还原时人工核对，不自动改写。
|   v5.0.0 白牌化：默认值改通用名，并允许用 DEPLOY_CONTAINER_APP /
|   DEPLOY_CONTAINER_SCHEDULER 覆盖。现场旧部署请在 .env 里配置实际容器名，
|   保持备份快照与现场一致；本配置不参与容器创建，改默认值不会影响运行中的容器。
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
        'container_app' => env('DEPLOY_CONTAINER_APP', 'docflow-app'),
        'container_scheduler' => env('DEPLOY_CONTAINER_SCHEDULER', 'docflow-scheduler'),
        'published_port' => '8080:80',
        'pull_policy' => 'never',
        'image_ref' => 'ghcr.io/qaz12332/docflow-local:latest',
        'volume_map' => './data/storage:/var/www/html/storage',
    ],

];
