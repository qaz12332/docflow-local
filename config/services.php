<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | GitHub 备份保险箱（v1.1.0 / T04 使用）
    |--------------------------------------------------------------------------
    |
    | token 为空 = 只做本地备份，不推云端（不报错、不阻塞）。
    | 走 GitHub Contents API，无需安装 gh CLI。
    | token 只从运行时 .env / 环境变量读取（BACKUP_GITHUB_TOKEN），
    | 任何 PHP 代码里都不允许出现令牌字面量；也绝不写进备份包配置快照。
    | 401 = 令牌失效、403 = 权限不足/限流，两者都会抛带语义的异常并写告警日志。
    |
    */
    'backup_github' => [
        'token' => env('BACKUP_GITHUB_TOKEN'),
        'owner' => env('BACKUP_GITHUB_OWNER', 'qaz12332'),
        'repo' => env('BACKUP_GITHUB_REPO', 'uplating-backup'),
        'branch' => env('BACKUP_GITHUB_BRANCH', 'main'),
        'path_prefix' => env('BACKUP_PATH_PREFIX', 'uplating'),
    ],

];
