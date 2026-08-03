# 优镀文件管理系统 · NAS 部署指南（GUI 点击版）

> 适用：绿联 UGOS（DX4600 等）、群晖 DSM、威联通 QTS 等带 Docker 图形界面的 NAS。  
> 全程鼠标点击，**不需要敲命令行**。命令只作为"可选进阶"附注。  
> 目标形态：三容器常驻（应用 + 定时备份 + 出网隧道），异地手机/电脑也能打开，数据自动备份到 GitHub 私有仓库。

---

## 0. 你要准备的三样东西

| 东西                   | 用途          | 大概多久  |
| -------------------- | ----------- | ----- |
| 一台装了 Docker 的 NAS    | 跑系统         | 已有    |
| 一个 Cloudflare 账号（免费） | 出网隧道，让外网能打开 | 10 分钟 |
| 一个 GitHub 账号（免费）     | 当备份保险箱      | 10 分钟 |

> 没有域名也能用 Cloudflare 的临时地址先验证（`*.trycloudflare.com`），但**临时地址重启就变**，长期使用建议绑域名。

---

## 1. 第一步：在 Cloudflare 建 Tunnel 并复制 Token

1. 打开 <https://dash.cloudflare.com> 注册/登录。
2. 左侧菜单点 **Zero Trust** → 首次进入会让你选套餐，选 **Free** 即可。
3. 左侧菜单 **Networks → Tunnels** → 点蓝色按钮 **Create a tunnel**。
4. 选 **Cloudflared** → 给隧道起名（比如 `uplating-nas`）→ **Save tunnel**。
5. 在 "Install and run a connector" 页面，找到一大串 `eyJhIjoi...` 开头的 **Token**（很长，别点复制错），**复制保存**（下一步填进 .env）。
6. 切到 **Public Hostname** 标签页 → **Add a public hostname**：
   - Subdomain：填 `docflow`（或你喜欢的名字）
   - Domain：选你托管在 Cloudflare 的域名（没有就先跳过这步，用临时地址）
   - Type：**HTTP**
   - URL：填 **`c`**（注意是容器名，不是 localhost）
   - 点 **Save**。

> 进阶附注：本方案用 **Token 模式**，不需要下载 cert.pem / config.yml，也不需要登录 Cloudflare CLI，NAS 上只需要把 Token 填进去。

---

## 2. 第二步：建 GitHub 备份仓库 + 申请访问令牌（PAT）

1. 打开 <https://github.com> 注册/登录。
2. 右上角 **+** → **New repository**：
   - Repository name：填 `uplating-backup`
   - 选 **Private**（私有，必须）
   - 不要勾选任何初始化选项 → **Create repository**。
3. 申请令牌：右上角头像 → **Settings** → 左侧最底部 **Developer settings** → **Personal access tokens** → **Fine-grained tokens** → **Generate new token**：
   - Token name：随便填（如 `uplating-backup-write`）
   - Expiration：选 90 天或更长
   - **Repository access**：选 **Only select repositories** → 勾选刚才的 `uplating-backup`
   - **Permissions → Repository permissions**：找到 **Contents** → 下拉改成 **Read and write**
   - 其余保持默认 → 拉到最下面 **Generate token**
   - **立即复制**生成的 `github_pat_...` 开头的令牌（只显示一次，关掉就没了）。
4. 把令牌填到 NAS 的 `BACKUP_GITHUB_TOKEN`（见下）。

> 进阶附注：只授权了备份仓库的 Contents 读写，最小权限，泄露也只影响这一个仓库。

---

## 3. 第三步：在 NAS 上部署（绿联 UGOS 示例）

> 群晖（Container Manager）或威联通（Container Station）菜单名略有不同，但流程一致：新建项目 → 粘贴 compose → 部署。

1. 在 NAS 的文件管理器里建一个文件夹（比如共享文件夹下 `uplating/`）。
2. 把本项目的 `deploy/docker-compose.nas.yml` 内容复制进去，命名 `docker-compose.yml`（或直接在 UI 里粘贴内容）。
3. 把本项目的 `deploy/.env.example` 内容复制进去，命名 **`.env`**，然后编辑：
   - `APP_URL`：改成你的隧道域名，如 `https://docflow.你的域名.com`（没域名先填 `http://localhost:8080`）
   - `CF_TUNNEL_TOKEN`：粘贴第一步复制的 Token
   - `BACKUP_GITHUB_TOKEN`：粘贴第二步的令牌；`BACKUP_GITHUB_OWNER` 填你的 GitHub 用户名；`BACKUP_GITHUB_REPO` 填 `uplating-backup`
   - `ADMIN_EMAIL / ADMIN_PASSWORD`：可改可不改（不改为默认，见下）
4. 打开 NAS 的 **Docker（或 Container Manager）** 应用 → 左侧 **项目（Projects）** → 点 **新增 / 创建项目**：
   - 项目名称：填 `uplating`
   - 路径/来源：选你刚才放 compose 的文件夹
   - 会自动读取 `docker-compose.yml` 和 `.env` → 点 **部署 / 应用**。
5. 等待 1~2 分钟（首次要拉镜像 + 自动初始化）。看到 **uplating-app** 状态为"运行中"即可。

> 三个容器：`uplating-app`（网站本体，端口 8080）、`uplating-scheduler`（每天 03:00 自动备份）、`uplating-tunnel`（出网隧道）。宿主 **8080:80** 保留——隧道万一挂了，内网还能用 `http://NAS的IP:8080` 直连。

---

## 4. 第四步：首次登录（必须改密）

1. 浏览器打开 `https://docflow.你的域名.com`（或内网 `http://NAS的IP:8080`）。
2. 看到登录页，用**默认管理员**登录：
   | 项  | 值                       |
   | -- | ----------------------- |
   | 邮箱 | `admin@u-plating.local` |
   | 密码 | `UPlating@2026`         |
   > ⚠️ 这是首次启动自动创建的初始管理员，**登录后会被强制修改密码**，请马上改掉，不要再用默认密码。
3. 按提示设置新密码（至少 8 位，含字母和数字）→ 自动进入系统首页。

---

## 5. 第五步：邀请同事（建号设初始密码）

1. 登录后，左侧菜单 **系统管理 → 用户管理**。
2. 点右上角 **+ 新增用户**。
3. 填姓名、邮箱（即登录账号）、**初始密码**（你定，口头告诉同事）。
4. 保存。同事用邮箱 + 你给的初始密码登录，**首次登录同样会被强制改密**。

---

## 6. 第六步：验证备份

1. 左侧 **系统管理 → 备份管理**。
2. 点 **⚡ 立即备份**，等几秒出现"备份完成"。
3. 页面显示"最近成功"时间；本地备份文件在容器内 `storage/backups/`。
4. 打开 GitHub 的 `uplating-backup` 仓库 → 应能看到 `backups/uplating/backup_xxx.sqlite.gz` 文件（若 `BACKUP_GITHUB_TOKEN` 留空则只做本地备份，属正常）。

> 之后每天凌晨 03:00 自动备份，本地保留 20 份、云端保留 30 份，自动清理最旧的。

---

## 7. 更新 / 升级到新版本

1. 在 NAS 的 Docker → 项目里选中 `uplating` → 点 **停止**。
2. 点 **编辑 / 重新构建**（或重新拉取镜像）→ **部署**。
3. 数据在命名卷里，重建不丢。

---

## 8. 忘记管理员密码怎么办

在 NAS 的 Docker → 容器里找到 **uplating-app** → 点 **终端 / 控制台** → 选 `/bin/bash`，粘贴这一行回车：

```bash
php artisan tinker --execute='$u=App\Models\User::first(); $u->password="NewPass@2026"; $u->must_change_password=true; $u->save(); echo "已重置为 NewPass@2026，登录后强制改密".PHP_EOL;'
```

看到"已重置"后用 `NewPass@2026` 登录并立即改密。

---

## 9. 常见问题

见 `docs/排障手册.md`（服务起不来 / 打不开 / 登录跳回 / 备份失败 / 隧道离线等）。
