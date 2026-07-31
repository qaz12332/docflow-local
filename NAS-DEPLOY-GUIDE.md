# U-plating 文档系统 — NAS 小白部署指南

> 适用：群晖(Synology) / 威联通(QNAP) 等带 Docker 的 NAS。
> 目标：在本机局域网用 `http://你的NAS内网IP:8080` 打开系统。

---

## 0. 一句话讲清"镜像从哪来"

- **GitHub** = 存放「代码 + 菜谱(`Dockerfile`/`docker-compose.yml`)」的地方，**不是**现成镜像。
- 我们**没有**把做好的镜像传到 Docker Hub，所以**不能直接 `docker pull`**。
- 你要做的是：把 GitHub 上的「菜谱」弄到 NAS 上，然后让 NAS 的 Docker **按菜谱自己构建镜像并运行**。
- NAS 有 Docker + 联网就能完成，不用你写代码。

---

## 1. 部署前准备（NAS 端）

| 检查项 | 要求 | 说明 |
|--------|------|------|
| Docker / Container Manager | 已安装 | 群晖在「套件中心」搜 **Container Manager**(老版本叫 Docker) 安装；威联通装 **Container Station**。 |
| 联网 | 能上公网 | 构建时要从网上下载基础镜像(几百 MB~1GB)。 |
| 磁盘空间 | 空闲 ≥ 3GB | 镜像 + 依赖 + 数据库。 |
| 内存 | ≥ 1GB 可用 | 构建中文字体缓存时较吃内存，建议 NAS 有 2GB+ 内存。 |
| CPU 架构 | x86 或 ARM 均可 | 官方 `node`/`php` 镜像自动适配架构，无需操心。 |

> ⚠️ 首次构建会比较慢（下载镜像 + 前端打包 + 生成中文字体），耐心等 5~15 分钟属正常。

---

## 2. 方法 A：群晖 Container Manager 图形界面（最推荐，不用敲命令）

### 第 1 步：把代码弄到 NAS
有两种拿代码的方式，选一个：

**方式 1（最简单）：电脑下载后上传**
1. 在电脑浏览器打开 GitHub 仓库页面 `https://github.com/qaz12332/docflow-local`。
2. 点绿色 **Code → Download ZIP**，下载到电脑并解压。
3. 群晖「File Station」里，进任意共享文件夹(如 `docker`)，**新建文件夹** `u-plating`，把解压出来的整个文件夹内容传进去（要包含 `Dockerfile`、`docker-compose.yml`、`docker` 文件夹等）。

**方式 2（仓库是公开时更快）：让 NAS 直接克隆**
- 群晖 Container Manager 的「项目」支持直接从 Git 仓库拉取，创建时填仓库地址 `https://github.com/qaz12332/docflow-local.git` 即可（私有仓库需填访问令牌，这里不展开）。

### 第 2 步：用「项目」一键构建运行
1. 打开 **Container Manager** → 左侧 **项目(Project)** → 点 **创建(Create)**。
2. 项目名称随便填，如 `u-plating`。
3. **来源** 选：
   - 用了方式 1 → 选「本地目录」，浏览到刚才上传的 `u-plating` 文件夹；
   - 用了方式 2 → 选「Git 仓库」，填 `https://github.com/qaz12332/docflow-local.git`。
4. 确认它读到了 `docker-compose.yml`（界面会显示内容），点 **下一步 / 部署(Deploy)**。
5. 等待进度条跑完（首次会构建镜像，见下方「首次启动」）。

### 第 3 步：确认运行
- 项目列表里 `u-plating` 状态变 **运行中**，容器名 `u-plating-docflow` 出现即成功。
- 浏览器访问 `http://<你的NAS内网IP>:8080`（群晖内网 IP 在「控制面板 → 网络」查看，形如 `192.168.1.xx`）。

---

## 3. 方法 B：SSH 命令行（任何 NAS 通用，更稳）

如果你愿意敲几行命令，这招最省事、最少踩坑。

### 第 1 步：开启 NAS 的 SSH
- 群晖：「控制面板 → 终端机和 SNMP → 启用 SSH 功能」，端口默认 22。
- 威联通：「控制台 → 网络与虚拟交换机 → 启用 SSH」。

### 第 2 步：连上 NAS 并拉代码
电脑上打开「终端」(Mac) 或「PowerShell」(Win)，执行：
```bash
ssh 你的NAS用户名@你的NAS内网IP
# 输入密码登录
```
登录后：
```bash
cd /volume1/docker        # 群晖共享目录，威联通可能是 /share/Container
git clone https://github.com/qaz12332/docflow-local.git
cd docflow-local
```

### 第 3 步：一键构建并运行
```bash
docker compose up -d --build
```
- 首次会下载基础镜像 → 装依赖 → 打包前端 → 生成中文字体，**等 5~15 分钟**。
- 看到容器启动后，浏览器开 `http://<NAS内网IP>:8080`。

> 查看实时日志：`docker compose logs -f`
> 停止：`docker compose down`　｜　重启：`docker compose restart`

---

## 4. 首次启动会自动做这些事（不用你管）
1. 建好运行所需目录并设置权限；
2. 自动建数据库表(`migrate`)；
3. 建立文件软链；
4. **生成中文字体缓存**（发邮件 PDF 用，首次约 10~30 秒，之后秒过）；
5. 启动网页服务。

完成后页面就是中文界面，可直接录入客户、开单、发邮件。

---

## 5. 日常使用 & 访问
- **局域网内**：任意电脑/手机浏览器输入 `http://<NAS内网IP>:8080`。
- **想外网访问**：在路由器做端口转发，或用群晖「反向代理」+ DDNS（进阶，按需搜教程）。
- 默认邮件是"只记录不真发"(`MAIL_MAILER=log`)，要真发邮件见第 7 节。

---

## 6. 数据在哪里 / 怎么备份
- 数据库、上传文件、字体缓存都存在 Docker **命名卷**里，不在代码目录，所以**重装系统/更新代码不会丢数据**。
- 备份数据库（在 NAS 上执行）：
  ```bash
  docker run --rm -v u-plating-docflow_db-data:/db -v /volume1/docker/backup:/out busybox \
    cp /db/database.sqlite /out/database.sqlite
  ```
  备份文件在 `docker/backup/database.sqlite`，拷走即可。

---

## 7. 配置真实发邮件（可选）
默认不发真邮件。要发，建一个配置文件覆盖：
1. 在 `u-plating` 文件夹里新建 `deploy/.env`，内容参考（照抄改掉尖括号部分）：
   ```env
   APP_URL=http://<NAS内网IP>:8080
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.你的邮箱服务商.com
   MAIL_PORT=465
   MAIL_USERNAME=你的邮箱@xxx.com
   MAIL_PASSWORD=邮箱授权码
   MAIL_FROM_ADDRESS=你的邮箱@xxx.com
   MAIL_FROM_NAME="东莞优镀表面技术有限公司"
   ```
2. 编辑 `docker-compose.yml`，把 `volumes` 里这行注释去掉：
   ```yaml
   - ./deploy/.env:/var/www/html/.env:ro
   ```
3. 重启：`docker compose up -d`（配置即生效）。

---

## 8. 升级到新版本
代码更新后（已 `git pull` 或重新上传）：
```bash
docker compose down
docker compose up -d --build
```
新数据库表会自动迁移，字体缓存不变则直接复用。

---

## 9. 常见卡点速查
| 现象 | 处理 |
|------|------|
| 构建卡很久 / 失败 | 多半是 NAS 内存不足或断网。确认 ≥1GB 空闲内存、能上网；重试 `docker compose up -d --build`。 |
| 打开 `:8080` 连不上 | 确认容器在「运行中」；确认 IP 正确；检查路由器/NAS 防火墙是否拦了 8080。 |
| 端口 8080 被占 | 改 `docker-compose.yml` 的 `8080:80` 为 `9090:80`，访问用 `:9090`。 |
| 发邮件 PDF 中文是方块 | 字体缓存没生成。进容器执行 `docker exec -it u-plating-docflow php artisan app:install-pdf-font`。 |
| NAS 是 ARM 架构 | 不用管，官方镜像自动适配。 |

---

## 10. 一句话总结
**代码从 GitHub 拿到 NAS → NAS 的 Docker 按 `docker-compose.yml` 自己构建镜像并运行 → 浏览器开 `NAS内网IP:8080`。** 整个过程 NAS 自己干，你只负责"拿代码 + 点部署"。

> 想更省事的话，我也可以帮你加一个「自动构建并上传镜像到仓库」的流程，以后你就能直接 `docker pull` 现成镜像、彻底不用构建。需要的话告诉我。

---

## 11. 进阶懒人法：直接拉现成镜像（已启用自动构建）

> 📦 **当前最新版本：v0.8.5 已发布。CI 已自动构建好镜像推到 GHCR，直接 `pull` 拉取就是最新版，无需自己构建。**
> 已部署过的 NAS，只需执行一次更新即可升级：
> ```bash
> docker compose -f docker-compose.pull.yml pull && docker compose -f docker-compose.pull.yml up -d
> ```

项目已配置 **GitHub Actions**：每次代码推到 `main`，GitHub 会自动构建镜像并推到 **GitHub 容器仓库(GHCR)**。你从此**不用再自己构建**。

> 镜像地址：`ghcr.io/qaz12332/docflow-local:latest`（同时支持 x86 和 ARM 架构的 NAS）

### 方法 C：用「拉取版」compose 一键跑（最简单）
1. 把仓库里的 **`docker-compose.pull.yml`** 这一个文件弄到 NAS（只要这一个文件，不用整个代码）。
2. 在它所在目录执行（图形界面同理：Container Manager 项目选这个文件）：
   ```bash
   docker compose -f docker-compose.pull.yml up -d
   ```
3. 浏览器开 `http://<NAS内网IP>:8080`。

### 注意事项
- **仓库是公开的** → 直接拉，不用登录。
- **仓库是私有的** → 拉之前先登录一次：
  ```bash
  docker login ghcr.io
  # 用户名 = 你的 GitHub 用户名
  # 密码 = GitHub 个人访问令牌(PAT)，需勾选 read:packages 权限
  ```
- 更新版本：`docker compose -f docker-compose.pull.yml pull && docker compose -f docker-compose.pull.yml up -d`
- 首次自动构建在 GitHub 云端完成（约 5~15 分钟），构建记录见仓库 **Actions** 标签页；构建成功后镜像才可被拉取。
- 数据卷(`db-data`/`storage-data`)与方法 A/B 通用，换方法不丢数据。
