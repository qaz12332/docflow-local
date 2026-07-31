#!/usr/bin/env bash
set -e

cd /var/www/html

# 确保 storage 子目录存在且可写（挂载卷初始为空）
mkdir -p storage/framework/{cache,sessions,views,testing} storage/app/public storage/logs
chown -R www-data:www-data storage

# 数据库迁移（已迁移则自动跳过）
php artisan migrate --force

# 创建 storage 软链（已存在则忽略）
php artisan storage:link || true

# 预生成邮件 PDF 中文字体缓存（storage/fonts，首次较慢；已存在则跳过）
php artisan app:install-pdf-font || true

# 确保运行用户可写
chown -R www-data:www-data storage bootstrap/cache database

# 前台运行 Apache
exec apache2-foreground
