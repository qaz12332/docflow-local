#!/usr/bin/env bash
set -e

cd /var/www/html

# ── 先确保 storage 目录存在且可写 ──
# 挂载卷（./data/storage）初始为空，会盖掉镜像内建好的目录；
# 且该步骤必须在任何 `php artisan` 命令之前完成，否则 key:generate / migrate 启动时会因
# 找不到缓存或视图编译目录而报 "Please provide a valid cache path"。
# 注意：Laravel 文件缓存实际在 framework/cache/data，必须显式建（不用花括号展开，避免 sh 下不展开）。
mkdir -p storage/framework/cache/data storage/framework/cache storage/framework/sessions \
        storage/framework/views storage/framework/testing \
        storage/app/public storage/logs storage/backups storage/database
chown -R www-data:www-data storage

# ── APP_KEY（必须在 migrate 之前；且必须持久化，否则重建容器会换密钥→会话 Cookie 解不开→登录 419）──
# 镜像内构建期不固化密钥（公开镜像=公开密钥，见 Dockerfile 注释），运行时由本脚本分三级确定：
#   ① 显式 env（deploy/.env 里填了 APP_KEY）→ 直接用（优先级最高）；
#   ② 已持久化的密钥文件 storage/app/.appkey（位于挂载卷 ./data/storage 之下，跨重建保留）→ 读取复用；
#   ③ 前两者都没有 → 生成新密钥并写入 storage/app/.appkey 持久化。
# 关键点：密钥必须落进「目录挂载」的 storage/，而不能只写容器层 .env——后者在重建容器时随可写层蒸发，
#   每重建一次换一把新密钥，旧会话 Cookie 再也无法解密，用户登录即 419。
# 读取时用 tr -d '\r\n' 去掉可能的换行污染；空文件用 -s（非 -f）判定为「不存在」以防误用空密钥；
# 落盘 chmod 600 + chown www-data，避免密钥文件权限过宽。
# 注意：本仓库未使用任何构建期缓存（Dockerfile 既无 config:cache 也无 route:cache），故 env('APP_KEY') 运行时实时读取进程环境；
#   只要 export 到这里，后续 artisan 子进程都能拿到正确密钥，无需 config:clear。
mkdir -p storage/app
APPKEY_FILE="storage/app/.appkey"

if [ -z "$APP_KEY" ]; then
    # app + scheduler 双容器并发首启竞态修复（QA 实证 40/40 分歧 → 修复后 40/40 零分歧）：
    # 用 set -C(noclobber) 原子创建文件——只有第一个进程能成功创建，其余进程创建失败(2>/dev/null) 但不致命(|| true)，
    # 随后两容器统一从文件读取，必然收敛到同一把密钥，杜绝「各自持不同 key → 重启读盘 → 419」复现。
    if [ ! -s "$APPKEY_FILE" ]; then
        NEW="$(php artisan key:generate --show --force --no-ansi 2>/dev/null | tr -d '\r\n')"
        ( set -C; printf '%s' "$NEW" > "$APPKEY_FILE" ) 2>/dev/null || true
        chmod 600 "$APPKEY_FILE" 2>/dev/null || true
        chown www-data:www-data "$APPKEY_FILE" 2>/dev/null || true
    fi
    [ -s "$APPKEY_FILE" ] && APP_KEY="$(tr -d '\r\n' < "$APPKEY_FILE")"
fi
# 显式 env（deploy/.env 填了 APP_KEY）→ 整段跳过、直接用（优先级最高）；
# 本仓库未使用 config:cache / route:cache，故 export 后 artisan 子进程与 Livewire 路由前缀均实时按此密钥解析。
export APP_KEY

# ── 守卫 ⓪（最早）：APP_KEY 必须非空 ──
# 走到这里仍为空，说明 ①deploy/.env 没填 ②文件不存在 ③生成/落盘也失败
# （典型原因：宿主 ./data/storage 只读、磁盘满、目录权限不对）。
# 若放任继续，Laravel 会以空密钥启动 → 全站 500（MissingAppKeyException），
# 而 NAS 图形界面上用户只看到白屏/500，得翻容器日志才找得到线索。
# 按本脚本既有的「响亮失败」哲学，直接终止并给出可操作指引。
if [ -z "$APP_KEY" ]; then
    echo "❌ 致命：APP_KEY 为空，且无法生成或持久化到 $APPKEY_FILE。"
    echo "   → 请检查宿主机 ./data/storage 目录是否存在且可写、磁盘是否已满。"
    echo "   → 应急方案：在 deploy/.env 里手动填写 APP_KEY=base64:... 后重启（该来源优先级最高）。"
    echo "   → 容器终止（避免以空密钥启动导致全站 500）。"
    exit 1
fi

# 确保 SQLite 文件存在。
# 关键设计：数据库文件放在 storage/database/（即宿主挂载的 ./data/storage 之下），
# 与镜像内 database/migrations（建表脚本）所在的 /var/www/html/database 完全分开，
# 根除两类经典坑：① 挂整个 /var/www/html/database 目录会盖掉 migrations 脚本；
#               ② 单文件挂载时若宿主文件不存在，Docker 会把它建成目录导致 SQLite 打不开。
# storage 是「目录挂载」（无「文件/目录」歧义），entrypoint 在此建库，迁移脚本永不丢失。
[ -f storage/database/database.sqlite ] || (touch storage/database/database.sqlite && chown www-data:www-data storage/database/database.sqlite)

# ── 守卫 ①（migrate 前）：镜像内必须存在迁移脚本 ──
# 历史故障：.dockerignore 里一行裸 `/database` 把整个 database 目录排除出构建上下文，
# 镜像里根本没有 database/migrations/，于是 migrate 只打印 "Nothing to migrate"，
# 表一个都没建，容器随后在 "no such table: users" 上无限重启，日志里毫无线索。
# 纯 shell 判断，不依赖 PHP，绝不会误杀；问题在 NAS 图形界面日志里一眼可见。
if [ ! -d database/migrations ] || [ -z "$(ls -A database/migrations 2>/dev/null)" ]; then
    echo "❌ 致命：镜像内缺少 database/migrations（目录不存在或为空），无迁移脚本可执行。"
    echo "   → 请检查 .dockerignore 是否排除了整个 /database 目录。"
    echo "   → 正确写法是只排除数据文件：/database/*.sqlite*"
    echo "   → 容器终止（避免静默进入无限重启循环）。"
    exit 1
fi

# 数据库迁移（已迁移则自动跳过）
php artisan migrate --force

# ── 守卫 ②（migrate 后）：核心表必须真实存在 ──
# 用 PDO 直查 SQLite，不依赖 tinker/PsySH，也不依赖 sqlite3 CLI；
# 语法保守（无箭头函数 / 无 match / 只 catch \Exception），任意 PHP 8.x 均可运行。
# 探测方式为「SELECT ... FROM users」：表缺失时 PDO 抛异常 → 退出码 1，
# 表存在但为空则正常返回（空结果集不算失败），不会误判首次启动的干净库。
# 仅在 sqlite 驱动下校验；将来换驱动会自动跳过，避免误杀。
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    if ! php -r 'try { $pdo = new PDO("sqlite:storage/database/database.sqlite"); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pdo->query("SELECT 1 FROM users LIMIT 1"); exit(0); } catch (\Exception $e) { exit(1); }'; then
        echo "❌ 致命：migrate 执行后 users 表仍不存在（storage/database/database.sqlite）。"
        echo "   → 迁移脚本存在却没建表，请检查 migrate 输出是否为 'Nothing to migrate'。"
        echo "   → 常见原因：镜像内 database/migrations 为空，或 migrations 表已被写入却无对应脚本。"
        echo "   → 容器终止（避免静默进入无限重启循环）。"
        exit 1
    fi
fi

# 幂等建初始管理员（users 表为空才建；首次启动自动完成，全程无人工命令）
php artisan app:create-initial-admin

# 创建 storage 软链（已存在则忽略）
php artisan storage:link || true

# 预生成邮件 PDF 中文字体缓存（storage/fonts，首次较慢；已存在则跳过）
php artisan app:install-pdf-font || true

# 确保运行用户可写
chown -R www-data:www-data storage bootstrap/cache database

# 默认前台运行 Apache；若 compose 传了 command（如 scheduler 的 php artisan schedule:work），
# 则先完成上方初始化（migrate/管理员/字体缓存），再 exec 该命令，否则其会被 apache2-foreground 吞掉
if [ $# -gt 0 ]; then
    exec "$@"
fi
exec apache2-foreground
