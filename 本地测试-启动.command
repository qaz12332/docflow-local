#!/bin/zsh
# ============================================================================
#  优镀文件管理系统 · 本地测试环境一键启动
#  双击本文件：启动本地服务器（独立数据库，与客户现场完全隔离）
#  浏览器打开 http://127.0.0.1:8000 即可测试
#  按 Ctrl+C 停止
# ============================================================================
set -e
cd "$(dirname "$0")"

echo "============================================"
echo "  优镀系统 · 本地测试环境"
echo "============================================"
echo "目录: $(pwd)"

# 检查 .env
if [ ! -f .env ]; then
    echo "❌ 缺少 .env 配置文件"
    exit 1
fi

# 确保数据库存在
mkdir -p storage/database
[ -f storage/database/database.sqlite ] || touch storage/database/database.sqlite

# 首次运行：自动迁移 + 初始化（后续运行会跳过）
TABLES=$(php artisan tinker --execute="echo count(DB::select(\"SELECT name FROM sqlite_master WHERE type='table'\"));" 2>/dev/null | tail -1)
if [ "$TABLES" = "0" ] || [ -z "$TABLES" ]; then
    echo "🔧 首次运行：初始化数据库..."
    php artisan migrate --force --no-ansi
    php artisan app:create-initial-admin --no-ansi
    php artisan app:install-pdf-font --no-ansi || true
    php artisan storage:link --no-ansi || true
fi

php artisan optimize:clear --no-ansi > /dev/null 2>&1

echo ""
echo "✅ 本地环境就绪"
echo "📱 浏览器打开: http://127.0.0.1:8000"
echo "👤 测试账号: admin@local.test"
echo "🔑 密码: 见启动输出或 .env（本地专用，与客户数据无关）"
echo "⚠️  这是独立测试库，客户真实数据不在本地"
echo "============================================"
echo ""

php artisan serve --host=127.0.0.1 --port=8000
