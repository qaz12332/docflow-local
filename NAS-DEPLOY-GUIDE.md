# 文件管理系统 · NAS 部署指南（GUI 点击版）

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

> **没有域名怎么办？** 分两种走法，先对号入座：
> - **有域名**（托管在 Cloudflare）：走下面第 1 章的完整流程（界面创建 Tunnel → 复制 Token）。
> - **没有域名**（先用临时地址测试）：Cloudflare 界面里 **Public Hostname 强制要求选域名，跳不过去**，所以临时地址**不走界面创建**——改用 Quick Tunnel（见第 1 章末尾「路线 B」），无需域名、无需 Token、无需登录 Cloudflare，部署后从容器日志拿一个 `https://xxx.trycloudflare.com` 临时地址即可。⚠️ 临时地址**每次重启都会变**，只适合先验证"异地能访问"，长期使用请买域名（十几块/年）。

---

## 1. 第一步：在 Cloudflare 建 Tunnel 并复制 Token

> **先选路线**：
> - **路线 A（有域名，推荐长期）**：按下面 1~6 步走，拿到 Token 填进 .env。
> - **路线 B（没域名，先用临时地址测试）**：**跳过整个第 1 章**，直接看文末「路线 B：无域名 → 临时地址（Quick Tunnel）」。

1. 打开 <https://dash.cloudflare.com> 注册/登录。
2. 左侧菜单点 **Zero Trust** → 首次进入会让你选套餐，选 **Free** 即可。
3. 左侧菜单 **Networks → Tunnels** → 点蓝色按钮 **Create a tunnel**。
4. 选 **Cloudflared** → 给隧道起名（比如 `docflow-nas`）→ **Save tunnel**。
5. 在 "Install and run a connector" 页面，找到一大串 `eyJhIjoi...` 开头的 **Token**（很长，别点复制错），**复制保存**（下一步填进 .env）。
6. 切到 **Public Hostname** 标签页 → **Add a public hostname**：
   - Subdomain：填 `docflow`（或你喜欢的名字）
   - Domain：选你托管在 Cloudflare 的域名（⚠️ 这里**必须有域名**，没有就跳到文末「路线 B」）
   - Type：**HTTP**
   - URL：填 **`app`**（注意是 compose 里的服务名，不是 localhost）
   - 点 **Save**。

> 进阶附注：本方案用 **Token 模式**，不需要下载 cert.pem / config.yml，也不需要登录 Cloudflare CLI，NAS 上只需要把 Token 填进去。

---

## 1.5 路线 B：无域名 → 临时地址（Quick Tunnel，零成本先验证）

**适用**：还没有域名，想先确认"异地能不能访问"。**不需要**注册 Cloudflare、**不需要** Token、**不需要**做上面任何界面操作。只需两步：① 用「附录 A」的 compose（cloudflared 已配成 Quick Tunnel 模式）；② 部署后从容器日志抄临时地址。

1. 用「附录 A」的 `docker-compose.yml`（**注意：附录 A 已经是 Quick Tunnel 模式，cloudflared 用的是 `--url http://app:80`，不再需要 Token**）。
2. `.env` 里 `TUNNEL_TOKEN=` 和 `CF_TUNNEL_TOKEN=` 都留空；`APP_URL` 先填 `http://localhost:8080`。
3. 按第 3 章正常部署。等 1~2 分钟，在 Docker 应用的**容器**列表里点开 **uplating-tunnel** → 点 **日志 / 查看日志**，往下翻找到类似：
   ```
   INF Registered tunnel connection connIndex=0 ...
   INF +--------------------------------------------------------------------------------------------+
   INF |  Your quick Tunnel has been created! Visit it at (it may take some time to be reachable):  |
   INF |  https://随机字符.trycloudflare.com                                                        |
   INF +--------------------------------------------------------------------------------------------+
   ```
   复制那个 `https://xxx.trycloudflare.com` 地址。
4. 把 `.env` 的 `APP_URL` 改成这个临时地址，然后在 Docker 项目里点 **重启 / 重新部署**（第 7 章有详细按钮），同事就能用这个地址异地访问了。

> ⚠️ **临时地址的代价**：① 地址是随机字符串，不好记；② **每次重启容器都会换一个新地址**，同事要重新拿地址；③ 仅适合验证，正式用请买域名后切回路线 A（域名十几块/年，教程第 7 章有升级步骤）。

---

## 2. 第二步：建 GitHub 备份仓库 + 申请访问令牌（PAT）

1. 打开 <https://github.com> 注册/登录。
2. 右上角 **+** → **New repository**：
   - Repository name：填 `docflow-backup`
   - 选 **Private**（私有，必须）
   - 不要勾选任何初始化选项 → **Create repository**。
3. 申请令牌：右上角头像 → **Settings** → 左侧最底部 **Developer settings** → **Personal access tokens** → **Fine-grained tokens** → **Generate new token**：
   - Token name：随便填（如 `docflow-backup-write`）
   - Expiration：选 90 天或更长
   - **Repository access**：选 **Only select repositories** → 勾选刚才的 `docflow-backup`
   - **Permissions → Repository permissions**：找到 **Contents** → 下拉改成 **Read and write**
   - 其余保持默认 → 拉到最下面 **Generate token**
   - **立即复制**生成的 `github_pat_...` 开头的令牌（只显示一次，关掉就没了）。
4. 把令牌填到 NAS 的 `BACKUP_GITHUB_TOKEN`（见下）。

> 进阶附注：只授权了备份仓库的 Contents 读写，最小权限，泄露也只影响这一个仓库。

---

## 3. 第三步：在 NAS 上部署（绿联 UGOS 示例）

> 群晖（Container Manager）或威联通（Container Station）菜单名略有不同，但流程一致：新建项目 → 粘贴 compose → 部署。

**你只需要准备 2 个文件**（不用自己写，直接复制本指南「附录 A / 附录 B」的内容改几处即可）：
| 文件名 | 作用 | 从哪里来 |
|---|---|---|
| `docker-compose.yml` | 告诉 NAS 跑哪 3 个容器 | 复制「附录 A」全文 |
| `.env` | 你的专属配置（网址/令牌/密码） | 复制「附录 B」全文，改 2~3 处 |

### 3.1 在 NAS 上建文件夹、放文件

1. 打开 NAS 的 **文件管理** 应用（绿联叫"文件"或"文件管理"）。
2. 在左侧找到你的**共享文件夹**（比如 `docker` 或 `共享`），进入后在空白处右键 → **新建文件夹**，命名为 **`docflow`**。
3. 进入 `docflow` 文件夹 → 点右上角 **上传** 按钮（或把电脑上的文件拖进窗口）。
4. 需要放进去两个文件（怎么生成见 3.2）：
   - `docker-compose.yml`
   - `.env`

### 3.2 怎么得到这两个文件（二选一）

**办法一：电脑上做好再上传（推荐）**
1. 在电脑上打开记事本（Windows）/ 文本编辑（Mac），把本指南「附录 A」的内容**全选复制**粘贴进去，文件名保存为 `docker-compose.yml`（注意：不是 `docker-compose.yml.txt`）。
2. 再新建一个记事本，把「附录 B」内容全选复制粘贴，按下面 3.3 的说明改 2~3 处，保存为 `.env`（同样别带 .txt 后缀）。
3. 把这两个文件通过 **上传** 拖进 NAS 的 `docflow` 文件夹。

**办法二：NAS 文件管理器里直接新建（绿联支持）**
1. 在 `docflow` 文件夹里点 **新建文件** → 名字填 `docker-compose.yml` → 把「附录 A」内容粘贴进去保存。
2. 同样新建 `.env` → 粘贴「附录 B」内容 → 按 3.3 修改 → 保存。

### 3.3 在 .env 里改这 2~3 处（其余别动）

| 行 | 改成什么 |
|---|---|
| `APP_URL=` 后面 | 路线 B（临时地址）先保持 `http://localhost:8080`；拿到临时地址后再改成 `https://xxx.trycloudflare.com` 并重启 |
| `BACKUP_GITHUB_TOKEN=` 后面 | 粘贴你的 GitHub 令牌（`github_pat_...`） |
| `TUNNEL_TOKEN=` / `CF_TUNNEL_TOKEN=` | 路线 B 留空即可（不删行，让 = 后面是空的） |

> ⚠️ **APP_URL 必须和你的真实访问地址一字不差**：用局域网 `http://NAS的IP:8080` 直连时，把 `APP_URL` 也设成 `http://NAS的IP:8080`（别用 https 隧道域名占位）；否则登录成功后会被重定向到一个打不开的网址。

### 3.4 准备系统镜像（二选一）

> 系统镜像有两个来源，选一种即可。**方式一（离线导入）最适合国内 NAS**——你的 NAS 访问 ghcr.io / docker.io 经常连不上或超时（报 `denied` 或 `Client.Timeout exceeded`），离线导入完全不依赖 NAS 网络；**方式二（登录拉取）适合 NAS 能正常访问 GitHub 的环境**。无论哪种，compose 已写 `pull_policy: never`，镜像就位后都**不会再联网**。

**方式一：离线导入（推荐，你已经下载好镜像文件的用这个）**
1. 打开 GitHub Releases：<https://github.com/qaz12332/docflow-local/releases> → 找到「系统镜像（NAS 离线导入）」这个 Release，下载两个文件：
   - `docflow-image.tar.gz`（系统本体镜像）
   - `cloudflared-image.tar.gz`（出网隧道镜像）
2. 把这两个文件上传到 NAS（任意目录，比如 `docflow/` 文件夹里）。
3. 打开 NAS 的 **Docker → 镜像**，点 **导入 / 加载 / Load**（不同品牌叫法不同）：
   - 选 `docflow-image.tar.gz` → 导入（导入后镜像名显示为 `ghcr.io/qaz12332/docflow-local:latest`）
   - 再选 `cloudflared-image.tar.gz` → 导入（导入后镜像名显示为 `cloudflare/cloudflared:latest`）
4. 两个镜像都出现后，跳过下面"方式二"，直接做 3.5。

> 💡 以后升级版本：重新下载 Releases 里最新的两个 tar.gz → 重新导入（同名会覆盖旧镜像）→ 在 3.5 里"重新部署/更新"项目即可。compose 的 `pull_policy: never` 保证全程不再联网。

**方式二：登录 GitHub 拉取（仅当 NAS 能访问 ghcr.io 才用）**
> ⚠️ 系统镜像在 GitHub 私有仓库，不登录直接拉会报 `denied`。

1. 生成"能读包"的 GitHub 令牌（1 分钟）：
   - 打开 <https://github.com/settings/tokens?type=beta> → **Generate new token**，名字填 `ghcr-read`
   - **Repository access** → **Only select repositories** → 勾选 **`docflow-local`**（系统仓库）
   - **Permissions → Repository permissions** → **Packages** → **Read**
   - 生成后复制 `github_pat_...`
2. 在 NAS 的 **Docker → 镜像 → 注册表/设置** 里添加 GHCR 登录：
   - 注册表：`ghcr.io`　用户名：`qaz12332`　密码：粘贴上面的 `github_pat_...`
3. 之后每次"重新部署"都会用这个登录态拉镜像。

### 3.5 创建 Docker 项目（关键步骤，逐按钮）

1. 打开 NAS 的 **Docker** 应用（绿联 UGOS 桌面上的 Docker/容器 图标）。
2. 看左侧菜单，点 **项目（Projects）**。
3. 点右上角 **创建项目 / 新建项目（Create project）**。
4. 填项目名：`docflow`（随便起，能认出来就行）。
5. **项目来源**：选 **文件夹路径 / 从文件夹创建**（不要选手动粘贴内容那个选项）→ 点 **选择文件夹** → 找到刚才的 `docflow` 文件夹 → 确认。系统会自动读到里面的 `docker-compose.yml` 和 `.env`。
6. 点 **创建 / 确定 / 应用**，开始部署。
7. 等待 1~2 分钟（离线导入则直接用本地镜像，首次启动自动初始化：建数据库 → 跑迁移 → 建初始管理员）。在「容器」列表里应看到 3 个容器状态为**运行中**：
   - `uplating-app`（网站本体）
   - `uplating-scheduler`（定时备份）
   - `uplating-tunnel`（出网隧道）

> ⚠️ 如果状态是"退出/失败"，不要慌，先看「9. 常见问题」或 `docs/排障手册.md`；最常见的两个原因是：① `.env` 没和 `docker-compose.yml` 放同一个文件夹；② 端口 8080 被占用（改 `.env` 里 `APP_PORT=8080` 为 8081 再重建）。

> 三个容器：`uplating-app`（网站本体，端口 8080）、`uplating-scheduler`（每天 03:00 自动备份）、`uplating-tunnel`（出网隧道）。宿主 **8080:80** 保留——隧道万一挂了，内网还能用 `http://NAS的IP:8080` 直连。
>
> ℹ️ 这三个容器名是**仓库 compose 文件里沿用的历史部署标识**，与本系统品牌无关，也不影响使用。新客户如需改名，只需同步修改 `docker-compose.yml` 的 `container_name`；已有现场请勿改动，以免中断备份脚本与运维链路。
>
> ℹ️ 备份包里的 `config-snapshot.json` 只记录容器名供还原时人工核对，不会自动改写 compose。已有现场如需让快照与实际容器一致，请在 `.env` 中设置 `DEPLOY_CONTAINER_APP` 与 `DEPLOY_CONTAINER_SCHEDULER` 为实际容器名（不设置时仅显示通用默认名，不影响运行与还原）。

---

## 4. 第四步：首次登录（必须改密）

1. 浏览器打开访问地址：路线 A 填 `https://docflow.你的域名.com`；**路线 B 填容器日志里的 `https://xxx.trycloudflare.com`**；内网测试都可用 `http://NAS的IP:8080`。
2. 看到登录页，用**默认管理员**登录：
   | 项  | 值                       |
   | -- | ----------------------- |
   | 邮箱 | `admin@docflow.local` |
   | 密码 | 你在 `.env` 的 `ADMIN_PASSWORD` 中设置的初始密码 |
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
4. 打开 GitHub 的 `docflow-backup` 仓库 → 应能看到 `backups/docflow/backup_xxx.sqlite.gz` 文件（若 `BACKUP_GITHUB_TOKEN` 留空则只做本地备份，属正常）。

> 之后每天凌晨 03:00 自动备份，本地保留 20 份、云端保留 30 份，自动清理最旧的。
>
> ℹ️ **首次登录后请先到「系统设置」填写公司名称并上传 LOGO**，商务文件表头会自动使用这些信息。旧版本现场若 `.env` 已配置历史目录前缀，会继续沿用原有备份路径；历史备份包下载后可直接用「备份管理 → 还原」恢复，无需任何迁移。

---

## 7. 更新 / 升级到新版本

1. 在 NAS 的 Docker → 项目里选中 `docflow` → 点 **停止**。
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

### 9.1 点「登录」闪一下、表单清空、无报错（= 419，不是 500）

**症状**：输入正确账号点登录，页面"闪一下"、输入框被清空回到空登录页、浏览器无任何报错弹窗。这一般是 Laravel **419 页面过期（CSRF / 会话对不上）**，而不是 500（大红报错的那种）。根因通常是**会话 cookie 没存住**：

1. **先查 `TRUSTED_PROXIES` 是否误设 `*`**：如果你是用局域网 `http://IP:8080` 直连，但 `.env` 里 `TRUSTED_PROXIES=*`，Laravel 会采信绿联反代 / Cloudflared 带来的 `X-Forwarded-Proto: https`，把请求误判成 https → 会话 cookie 被打上 `Secure` → 浏览器在纯 http 页面拒绝保存 → 下一请求没有会话 → CSRF 对不上 → 419。
   → **解决**：局域网直连时把 `TRUSTED_PROXIES` 改成**留空**（只有走 Cloudflare Tunnel(https) 才填 `*`）。
2. **再查 `SESSION_SECURE_COOKIE` 是否与访问协议一致**：局域网 http 直连应**留空**（cookie 不标 Secure，http 下能存住）；仅走 Tunnel(https) 才设 `true`。
3. **按访问方式二选一配置（两者必须配套，不可混用）**：
   - **局域网 `http://IP:8080` 直连** → `TRUSTED_PROXIES` 留空 + `SESSION_SECURE_COOKIE` 留空（cookie 不加 secure，http 页能存住，登录正常）；
   - **仅走 Cloudflare Tunnel(https)** → `TRUSTED_PROXIES=*` + `SESSION_SECURE_COOKIE=true`（信任代理以采信 https、cookie 标 secure，避免登录后 http 跳转死循环）。
   - ⚠ Tunnel 场景漏设 `TRUSTED_PROXIES` 会 419；局域网场景误设 `*` 也会 419。
4. **`APP_KEY` 现在会自动持久化（无需手动填、也不要进容器执行命令）**：新版本首次启动会自动生成密钥并存到 `data/storage/app/.appkey`，之后重建容器自动复用，不会因换密钥掉登录。只有**从旧版本升级**的用户，第一次重建容器时会换一次新密钥（旧会话全失效，属正常一次性行为）——若此时点登录"闪一下就回来"，先按 **Ctrl+F5 强制刷新**清掉旧 cookie，再登录即可，之后不会再发生。

---

## 附录 A：docker-compose.yml（完整内容，直接全选复制）

> 这是**路线 B（临时地址）**版本，cloudflared 已配成 Quick Tunnel 模式（`--url http://app:80`），不需要 Token。
> 以后买了域名想切路线 A：把 cloudflared 的 `command` 改回 `tunnel --no-autoupdate run --token ${CF_TUNNEL_TOKEN}` 并把 Token 填进 `.env` 即可。

```yaml
services:
  app:
    image: ghcr.io/qaz12332/docflow-local:latest
    # 离线部署保险：镜像已手动导入 NAS，禁止 compose 再去联网拉取（见 3.4 方式一）
    pull_policy: never
    container_name: uplating-app
    ports:
      - "8080:80"
    env_file:
      - ./.env
    volumes:
      - ./data/storage:/var/www/html/storage
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "curl", "-f", "http://localhost/up"]
      interval: 30s
      timeout: 5s
      retries: 3
      start_period: 20s

  scheduler:
    image: ghcr.io/qaz12332/docflow-local:latest
    # 离线部署保险：同上，禁止联网拉取
    pull_policy: never
    container_name: uplating-scheduler
    command: php artisan schedule:work
    env_file:
      - ./.env
    volumes:
      - ./data/storage:/var/www/html/storage
    restart: unless-stopped
    depends_on:
      - app

  cloudflared:
    image: cloudflare/cloudflared:latest
    # 离线部署保险：cloudflared 镜像也需手动导入，禁止联网拉取
    pull_policy: never
    container_name: uplating-tunnel
    # 路线 B：Quick Tunnel 临时地址模式（无需 Token；从容器日志抄 https://xxx.trycloudflare.com）
    # 注意：临时地址用 `tunnel --url`，不能加 run（run 要求指定隧道名/ID，会报 requires ID or name）
    command: tunnel --no-autoupdate --url http://app:80
    restart: unless-stopped
    depends_on:
      - app
```

## 附录 B：.env（完整内容，直接全选复制后改 2~3 处）

> 把 `BACKUP_GITHUB_TOKEN=` 后面改成你的 GitHub 令牌；`TUNNEL_TOKEN=` / `CF_TUNNEL_TOKEN=` 路线 B 留空；`APP_URL` 拿到临时地址后再改。

```bash
# ── 应用 ──
APP_URL=http://localhost:8080
# ⚠ APP_URL 必须与你真实访问地址一字不差：用局域网 http://NAS的IP:8080 直连时这里也填 http://NAS的IP:8080（别用 https 隧道域名占位），否则登录成功后会跳到一个打不开的网址。
APP_TIMEZONE=Asia/Shanghai
# ℹ️ 留空即可：首次启动会自动生成并持久化到 data/storage/app/.appkey，之后重建容器会自动复用、不会掉登录。
#   若你想手动固定也可以，填了以填的为准（优先级最高）。
APP_KEY=

# ── 初始管理员（首次启动自动创建；登录后强制改密）──
ADMIN_NAME=管理员
ADMIN_EMAIL=admin@docflow.local
ADMIN_PASSWORD=请自行设置初始密码

# ── SQLite（单文件挂载 + DELETE 模式）──
# DELETE 避免 app/scheduler 两容器各自持有独立 WAL 导致数据视图不一致
DB_JOURNAL_MODE=DELETE
DB_BUSY_TIMEOUT=5000
DB_SYNCHRONOUS=NORMAL

# ── 反向代理（仅 Cloudflare Tunnel(https) 场景需要；局域网 http 直连请留空，否则会被误判 https 导致 419）──
TRUSTED_PROXIES=
# ℹ️ 局域网 http://IP:8080 直连 → 留空；仅走 Cloudflare Tunnel(https) 才填 *。

# ── Cloudflare Tunnel（路线 B 临时地址：下面两个都留空）──
TUNNEL_TOKEN=
CF_TUNNEL_TOKEN=

# ── GitHub 备份保险箱 ──
BACKUP_GITHUB_TOKEN=github_pat_改成你的令牌
BACKUP_GITHUB_OWNER=qaz12332
BACKUP_GITHUB_REPO=docflow-backup
BACKUP_GITHUB_BRANCH=main
BACKUP_PATH_PREFIX=docflow
BACKUP_KEEP_LOCAL=20
BACKUP_KEEP_REMOTE=30
BACKUP_DAILY_AT=03:00
```
