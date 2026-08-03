#!/usr/bin/env bash
set -e

cd /var/www/html

# 确保 storage 子目录存在且可写（挂载卷初始为空）
mkdir -p storage/framework/{cache,sessions,views,testing} storage/app/public storage/logs storage/backups
chown -R www-data:www-data storage

# 确保 SQLite 文件存在（首次挂空卷时 database/ 是空目录）
[ -f database/database.sqlite ] || (touch database/database.sqlite && chown www-data:www-data database/database.sqlite)

# 数据库迁移（已迁移则自动跳过）
php artisan migrate --force

# 幂等建初始管理员（users 表为空才建；首次启动自动完成，全程无人工命令）
php artisan app:create-initial-admin

# 创建 storage 软链（已存在则忽略）
php artisan storage:link || true

# 预生成邮件 PDF 中文字体缓存（storage/fonts，首次较慢；已存在则跳过）
php artisan app:install-pdf-font || true

# 确保运行用户可写
chown -R www-data:www-data storage bootstrap/cache database

# 前台运行 Apache
exec apache2-foreground
