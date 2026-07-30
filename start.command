#!/usr/bin/env bash
# 优镀文件管理系统 — 本地一键启动脚本
# 功能：拉取 GitHub 最新代码（最多等 30 秒，超时则用本地代码）
#       -> 构建前端资源（本地有 node 时）
#       -> 启动本地服务（端口 8000）
#       -> 自动打开浏览器
#
# 用法：
#   ./start.sh            在终端运行
#   （如需双击启动，把本文件改名为 start.command 即可在 macOS 文件夹中双击）
# 停止服务：
#   pkill -f 'artisan serve'   或   kill <启动日志里的 PID>

set -u

# 切换到脚本所在目录（无论从哪里调用都能定位项目）
cd "$(dirname "$0")" || exit 1

echo "🔄 正在拉取 GitHub 最新代码（最多等待 30 秒）..."
if timeout 30 git pull --quiet 2>/dev/null; then
  echo "✅ 代码已更新到最新"
else
  echo "⚠️  拉取超时或失败，将使用本地代码继续启动"
fi

# 构建前端资源（仅在本地存在 node_modules 与 npm 时尝试）
if [ -d node_modules ] && command -v npm >/dev/null 2>&1; then
  echo "🎨 正在构建前端资源..."
  if timeout 120 npm run build >/dev/null 2>&1; then
    echo "✅ 前端资源已构建"
  else
    echo "⚠️  前端构建跳过，使用已有资源"
  fi
fi

echo "🚀 正在启动本地服务 http://127.0.0.1:8000 ..."
nohup php artisan serve --port=8000 > storage/serve.log 2>&1 &
SERVER_PID=$!
disown

# 等待服务就绪（最多 10 秒）
for i in $(seq 1 10); do
  if curl -s -o /dev/null http://127.0.0.1:8000/ 2>/dev/null; then break; fi
  sleep 1
done

# 打开浏览器（macOS）
if command -v open >/dev/null 2>&1; then
  open http://127.0.0.1:8000
fi

echo "✅ 服务已启动（进程 PID $SERVER_PID）"
echo "   如需停止：pkill -f 'artisan serve'"
