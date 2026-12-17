#!/bin/zsh
# ============================================================================
#  文件管理系统 · 一键启动脚本（macOS）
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
( git pull origin main --ff-only > /tmp/docflow_gitpull.log 2>&1 ) &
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
    echo "⚠️  拉取未成功：$(tail -n 1 /tmp/docflow_gitpull.log 2>/dev/null)"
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

# 4.1.1) 幂等创建初始管理员（无管理员时自动补建；已有管理员则跳过，安全幂等）
#        保证本机双击启动后文档承诺的默认管理员邮箱 admin@docflow.local 可用（初始密码取 .env 的 ADMIN_PASSWORD）
echo "👤 检查初始管理员..."
"$PHP_BIN" artisan app:create-initial-admin 2>&1 | tail -7 || echo "⚠️  初始管理员创建未执行（将跳过，可稍后手动执行 php artisan app:create-initial-admin）"

# 4.2) 启动前自动备份数据库（兜底，防止意外清空后数据丢失）
#      - 备份放 storage/backups/，文件名前缀 auto_before_start_ 与设置页手动备份 backup_* 区分
#      - 仅保留最近 10 份自动备份，避免磁盘被占满
#      - 备份失败不影响启动
echo "💾 启动前自动备份数据库..."
DB_FILE="storage/database/database.sqlite"
BACKUP_DIR="storage/backups"
if [ -f "$DB_FILE" ]; then
  mkdir -p "$BACKUP_DIR"
  BK_TS="$(date +%Y%m%d_%H%M%S)"
  BK_NAME="auto_before_start_${BK_TS}.sqlite"
  if cp "$DB_FILE" "$BACKUP_DIR/$BK_NAME" 2>/dev/null; then
    echo "✅ 数据库已备份: $BK_NAME"
    # 仅保留最近 10 份自动备份（ls -t 按时间倒序，跳过前 10 个其余删除）
    ls -1t "$BACKUP_DIR"/auto_before_start_*.sqlite 2>/dev/null | tail -n +11 | xargs rm -f 2>/dev/null || true
  else
    echo "⚠️  数据库备份失败（不影响启动，可稍后在设置页手动备份）"
  fi
else
  echo "⚠️  未找到数据库文件，跳过备份（首次运行将自动创建空库）"
fi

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
  # 智能判断是否需要构建：node_modules 缺失 / 构建产物缺失 / 配置比产物更新 才构建
  NEED_BUILD=0
  if [ ! -d node_modules ]; then
    NEED_BUILD=1
  elif [ ! -f public/build/manifest.json ]; then
    NEED_BUILD=1
  elif [ package.json -nt public/build ] || [ vite.config.js -nt public/build ]; then
    NEED_BUILD=1
  fi

  if [ "$NEED_BUILD" -eq 0 ]; then
    echo "✅ 前端资源已是最新，跳过构建"
  else
    # 构建整体套一层 240 秒超时围栏。
    # 关键：用「哨兵文件」判断完成，而非 kill -0 轮询 PID ——
    # 子 shell 结束后会变成僵尸进程，kill -0 对僵尸仍返回"存活"，
    # 会导致循环空等满 240 秒（每次启动都像卡死）。哨兵文件在构建一结束就写入，循环立即跳出。
    echo "🔨 正在安装依赖并构建前端（超时 240 秒将使用已有资源）..."
    set +e
    NPM_DONE="/tmp/docflow_npm_done_$$"
    rm -f "$NPM_DONE"
    (
      if [ ! -d node_modules ]; then
        if [ -f package-lock.json ]; then
          npm ci --no-audit --no-fund > /tmp/docflow_npm.log 2>&1 || npm install --no-audit --no-fund > /tmp/docflow_npm.log 2>&1
        else
          npm install --no-audit --no-fund > /tmp/docflow_npm.log 2>&1
        fi
      fi
      npm run build > /tmp/docflow_build.log 2>&1
      echo $? > "$NPM_DONE"
    ) &
    NPM_PID=$!
    # 轮询哨兵文件（最多 240 秒 = 480 次 × 0.5 秒），打点表示仍在构建
    for i in $(seq 1 480); do
      if [ -f "$NPM_DONE" ]; then break; fi
      printf "." 2>/dev/null
      sleep 0.5
    done
    echo ""
    if [ -f "$NPM_DONE" ]; then
      BUILD_RC=$(cat "$NPM_DONE" 2>/dev/null)
      if [ "$BUILD_RC" = "0" ]; then
        echo "✅ 前端资源已构建"
      else
        echo "⚠️  构建失败（使用已有资源）：$(tail -n 3 /tmp/docflow_build.log 2>/dev/null)"
      fi
    else
      # 240 秒仍未完成 → 终止整个构建进程树（npm + vite 子进程），使用已有资源
      echo "⏱  依赖安装/构建超过 240 秒，终止并使用已有资源"
      pkill -P "$NPM_PID" 2>/dev/null     # 直接子进程 npm
      pkill -f "vite build" 2>/dev/null    # vite 孙进程
      kill "$NPM_PID" 2>/dev/null
      sleep 1
    fi
    rm -f "$NPM_DONE"
    set -e
  fi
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
