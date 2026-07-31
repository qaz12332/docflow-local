#!/bin/zsh
# ============================================================================
#  优镀文件管理系统 · 一键启动脚本（macOS）
#  双击本文件即可：拉取 GitHub 最新代码 → 构建前端 → 确保运行环境
#                  → 运行迁移 → 启动服务 → 打开浏览器
#  终端窗口保持打开以显示日志；按 Ctrl+C 或服务退出即关闭。
# ============================================================================

set -e

# 1) 无论在哪打开，都定位到脚本所在工程目录
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$SCRIPT_DIR"
echo "📂 工程目录: $SCRIPT_DIR"

# 2) 拉取 GitHub 最新代码（远程地址走本机凭据助手）
#    策略：最多等待 30 秒。超时或失败则放弃拉取，直接使用本地现有代码启动。
echo "🔄 正在拉取 GitHub 最新代码（超时 30 秒将使用本地代码）..."
set +e   # 拉取可能失败/超时，不应中断后续启动流程
PULL_RC=0
( git pull origin main --ff-only > /tmp/uplating_gitpull.log 2>&1 ) &
PULL_PID=$!
# 每 0.5 秒检测一次，最多 60 次 = 30 秒
for i in $(seq 1 60); do
  if ! kill -0 "$PULL_PID" 2>/dev/null; then break; fi
  sleep 0.5
done
if kill -0 "$PULL_PID" 2>/dev/null; then
  # 30 秒仍未结束 → 超时，终止拉取，直接使用本地代码
  echo "⏱  拉取超过 30 秒无响应，终止拉取，直接使用本地代码启动"
  kill "$PULL_PID" 2>/dev/null
  wait "$PULL_PID" 2>/dev/null
  rm -f .git/index.lock 2>/dev/null   # 清理可能被中断留下的锁文件
else
  wait "$PULL_PID" 2>/dev/null; PULL_RC=$?
  if [ "$PULL_RC" -eq 0 ]; then
    echo "✅ 代码已更新到最新"
  else
    echo "⚠️  拉取未成功：$(tail -n 1 /tmp/uplating_gitpull.log 2>/dev/null)"
    echo "   将使用本地现有代码启动"
  fi
fi
set -e

# 3) PHP 运行时（优先 WorkBuddy 托管，否则用系统 PATH 中的 php；可用 PHP_BIN 覆盖）
PHP_BIN="${PHP_BIN:-php}"
if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
  echo "❌ 未找到 PHP。请先安装 PHP 8.1+ 并加入 PATH，或设置 PHP_BIN 环境变量指向 php 可执行文件。"
  exit 1
fi
echo "🐘 PHP: $("$PHP_BIN" -v 2>/dev/null | head -1)"

# 4) 依赖体检：vendor / .env / APP_KEY
echo "🔍 检查运行依赖..."
if [ ! -f vendor/autoload.php ]; then
  echo "⚠️  未检测到 vendor，尝试 composer install（需要本机已安装 composer）..."
  if command -v composer >/dev/null 2>&1; then
    composer install --no-interaction --prefer-dist 2>&1 | tail -5 || true
  else
    echo "❌ 未安装 composer，无法自动安装 PHP 依赖。请手动执行：composer install"
    exit 1
  fi
fi
if [ ! -f .env ]; then
  echo "⚠️  缺少 .env，正在从 .env.example 复制..."
  cp .env.example .env
fi
# APP_KEY 缺失则生成（已存在则不覆盖，以免登录态失效）
if ! grep -q "^APP_KEY=base64" .env 2>/dev/null; then
  "$PHP_BIN" artisan key:generate 2>&1 | tail -1 || true
fi
echo "✅ 依赖检查通过"

# 4.1) 数据库迁移（确保拉取新代码后表结构是最新的）
echo "🗄  检查并运行数据库迁移..."
"$PHP_BIN" artisan migrate --force 2>&1 | tail -3 || echo "⚠️  迁移未执行（可能无需迁移或暂时失败，将使用现有数据库）"

# 5) 构建前端资源（优先 WorkBuddy 托管 Node 22，其次系统 node）
echo "🎨 准备前端资源..."
NODE_BIN_DIR="/Users/kuncao/.workbuddy/binaries/node/versions/22.22.2/bin"
if [ -x "$NODE_BIN_DIR/node" ]; then
  export PATH="$NODE_BIN_DIR:$PATH"
  echo "  使用托管 Node: $("$NODE_BIN_DIR/node" -v 2>/dev/null)"
elif command -v node >/dev/null 2>&1; then
  echo "  使用系统 Node: $(node -v 2>/dev/null)"
else
  echo "⚠️  未找到 Node.js，跳过前端构建（将使用已有资源；若资源缺失请手动执行 npm run build）"
fi

if command -v npm >/dev/null 2>&1; then
  # 安装依赖 + 构建整体套一层超时围栏：最多 240 秒。
  # 任何网络/权限异常导致卡死都会被终止，随后使用已有资源启动，不让一键启动卡住。
  echo "🔨 正在安装依赖并构建前端（超时 240 秒将使用已有资源）..."
  set +e
  (
    if [ -f package-lock.json ]; then
      npm ci --no-audit --no-fund > /tmp/uplating_npm.log 2>&1 || npm install --no-audit --no-fund > /tmp/uplating_npm.log 2>&1
    else
      npm install --no-audit --no-fund > /tmp/uplating_npm.log 2>&1
    fi
    npm run build > /tmp/uplating_build.log 2>&1
  ) &
  NPM_PID=$!
  for i in $(seq 1 480); do
    if ! kill -0 "$NPM_PID" 2>/dev/null; then break; fi
    sleep 0.5
  done
  if kill -0 "$NPM_PID" 2>/dev/null; then
    echo "⏱  依赖安装/构建超过 240 秒，终止并使用已有资源"
    kill "$NPM_PID" 2>/dev/null; wait "$NPM_PID" 2>/dev/null
  else
    wait "$NPM_PID" 2>/dev/null; NC=$?
    if [ "$NC" -eq 0 ]; then echo "✅ 前端资源已构建"; else echo "⚠️  构建失败：$(tail -n 3 /tmp/uplating_build.log 2>/dev/null)"; fi
  fi
  set -e
else
  echo "⚠️  未找到 npm，跳过前端构建"
fi

# 6) 若 8000 端口已被旧实例占用，先重启（一键重启体验）
PORT=8000
if command -v lsof >/dev/null 2>&1 && lsof -ti:"$PORT" >/dev/null 2>&1; then
  echo "🔁 检测到已有实例，正在重启..."
  lsof -ti:"$PORT" | xargs kill 2>/dev/null || true
  sleep 1
fi

# 7) 启动服务（后台），端口就绪后打开浏览器
echo "🚀 启动服务中..."
"$PHP_BIN" artisan serve --port="$PORT" &
SERVER_PID=$!

for i in $(seq 1 40); do
  if curl -s -o /dev/null "http://127.0.0.1:$PORT/" 2>/dev/null; then break; fi
  sleep 0.5
done

echo "🌐 正在打开浏览器 http://127.0.0.1:$PORT"
open "http://127.0.0.1:$PORT" || true

echo "✅ 已启动（进程 PID=$SERVER_PID）。下方为实时访问日志；关闭此窗口或 Ctrl+C 即可停止服务。"
wait $SERVER_PID
