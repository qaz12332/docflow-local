# 文档自动化系统 — Docker 部署指南（v0.8.4）

> 说明：SQLite 单机版，无需额外数据库服务，一条命令即可在任意装了 Docker 的机器上跑起来。

## 一、推送状态（本会话已确认）

- `eb8eb53` v0.8.3 邮件发送（PDF 附件）+ 采购订单自动入账 + PDF 中文字体基建
- `adb6763` v0.8.4 Docker 分发
- 两个提交均已 `git push origin main` 上库，`main` 与 `origin/main` 已同步。

## 二、部署文件清单

| 文件 | 作用 |
|------|------|
| `Dockerfile` | 多阶段构建：node 构建前端 → composer 装生产依赖 → php:8.4-apache-bookworm 运行镜像 |
| `docker/entrypoint.sh` | 容器启动脚本：建目录/权限、迁移、storage 软链、预生成中文字体缓存、前台跑 Apache |
| `docker-compose.yml` | 一键编排：命名卷持久化 database + storage，映射 8080:80 |
| `.dockerignore` | 排除 `.env`/依赖/运行时数据（**保留 `.env.example`**，构建时用它生成镜像内置 .env） |
| `README.md`「Docker 部署」节 | 与上述一致的中文说明 |

## 三、架构（多阶段镜像）

```
阶段1 node:22        ── npm ci + npm run build ──▶ public/build（前端产物）
阶段2 composer:2      ── composer install --no-dev ──▶ vendor（生产 PHP 依赖）
阶段3 php:8.4-apache-bookworm  ── 拼装代码 + 上面两份产物 + 开 gd/intl/zip/opcache
                       ── Apache rewrite，docroot=/var/www/html/public
                       ── 生成生产 .env（APP_KEY 自动生成）
                       ── entrypoint 负责迁移/软链/字体缓存
```

镜像内置 `.env`（默认 `APP_ENV=production`、`APP_DEBUG=false`、自动 `key:generate`、路由缓存），**零配置即可启动**。

## 四、快速开始

```bash
# 在项目根目录
docker compose up -d --build

# 浏览器访问
open http://localhost:8080
```

首次启动（entrypoint 自动执行）：
1. 创建 `storage/framework/*` 子目录并修正 `www-data` 权限；
2. `php artisan migrate`（已迁移则跳过）；
3. `php artisan storage:link`（上传文件软链）；
4. `php artisan app:install-pdf-font`（**首次生成中文字体缓存约需 10–30s**，之后命中缓存秒过）；
5. 前台运行 Apache。

## 五、数据持久化

`docker-compose.yml` 用一个**命名卷**持久化，容器重建/升级不丢数据：

- `storage-data`→ `/var/www/html/storage`（SQLite 库 `storage/database/database.sqlite`、上传文件、字体缓存 `storage/fonts`、日志、备份）

> ℹ️ 下文出现的容器名/卷名是仓库 compose 里沿用的历史部署标识，与品牌无关。已有现场请勿改动；新客户可在 compose 中自行改名。

查看/备份卷：
```bash
docker volume ls | grep docflow
# 备份数据库（库位于 storage 卷内 storage/database/database.sqlite）
docker run --rm -v docflow-app_storage-data:/data -v $PWD/backup:/out busybox \
  cp /data/database/database.sqlite /out/database.sqlite
```

## 六、访问与端口

| 项 | 值 |
|----|----|
| 容器端口 | 80（Apache） |
| 宿主机端口 | 8080（可在 `docker-compose.yml` 改 `ports`） |
| 访问地址 | `http://localhost:8080` |
| `APP_URL` | 默认 `http://localhost:8080`（改端口时同步改 compose `environment.APP_URL` 或自定义 .env） |

## 七、自定义配置（真实 SMTP 发信等）

镜像内置默认 `.env` 用 `MAIL_MAILER=log`（只记录不发）。要真发邮件或固定 `APP_KEY`：

1. 建 `deploy/.env`（复制 `.env.example`，填好 `MAIL_*` 段，参考下）。
2. 在 `docker-compose.yml` 的 `app.volumes` 取消注释挂载：

```yaml
    volumes:
      - db-data:/var/www/html/database
      - storage-data:/var/www/html/storage
      - ./deploy/.env:/var/www/html/.env:ro   # 取消这行注释
```

`deploy/.env` 关键字段：
```env
APP_URL=http://localhost:8080
APP_KEY=base64:xxxx            # 可选：固定密钥，避免卷重建后 session 失效
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=465
MAIL_USERNAME=you@your-domain.com
MAIL_PASSWORD=your_password
MAIL_FROM_ADDRESS=you@your-domain.com
MAIL_FROM_NAME="客户公司（请在系统设置中填写）"
```

> 改完配置后重启容器：`docker compose up -d`（挂载 .env 用 `:ro`，容器不会覆盖你的文件）。

## 八、手动构建 / 运行（不用 compose）

```bash
docker build -t docflow-app .

docker run -d -p 8080:80 \
  -v docflow-db:/var/www/html/database \
  -v docflow-storage:/var/www/html/storage \
  --name docflow-app \
  docflow-app

# 查看日志
docker logs -f docflow-app
```

## 九、升级 / 重建

代码更新后（已 `git pull`）：
```bash
docker compose down
docker compose up -d --build
```
入口脚本的 `migrate` 会自动跑新迁移；字体缓存若版本无变化则直接复用。

## 十、排错

| 现象 | 原因 / 处理 |
|------|------|
| 首屏慢 / 发邮件 PDF 中文变方块 | 字体缓存未生成。进容器跑 `php artisan app:install-pdf-font`（需 512M+ 内存，脚本内会自动提到 1024M）。 |
| 500 错误 / 写入失败 | 卷权限。`docker exec docflow-app ls -la storage` 确认属主 `www-data`；entrypoint 已自动 chown，极少见。 |
| 端口 8080 被占用 | 改 `docker-compose.yml` 的 `8080:80` 为 `9090:80` 等，并同步 `APP_URL`。 |
| 静态资源 404 | 前端没构建进镜像。确认 `public/build` 存在；重 `docker compose up -d --build`。 |
| 邮件只记录不发 | 默认 `MAIL_MAILER=log`，按第七节挂自定义 `.env` 切到 `smtp`。 |

## 十一、重要提醒

- **沙箱环境无 Docker 守护进程，镜像未在此构建/验证**。请在你本机执行 `docker compose up -d --build` 跑一遍；若有运行时问题把日志贴给我即可。
- 镜像已 `gitignore` 掉 `.env`，但 `.env.example` 已保留进镜像构建上下文；切勿把含真实密钥的 `.env` 提交到仓库。
- SQLite 单机版适合单人/单公司使用；如需多实例并发写入，请改用外部数据库。
