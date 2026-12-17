# 文件管理系统 · 多用户化 + 常驻部署 系统设计

> 版本：v1.1.0（自 v1.0.2 增量演进）
> 架构师：高见远（Gao）
> 原则：**增量设计、复用现有栈、最小变更**。不重写任何已稳定的模块。

---

## 0. 设计基线速览（读代码得出的事实）

| 事实 | 影响 |
|---|---|
| `users` / `password_reset_tokens` / `sessions` 三张表**已存在**（Laravel 默认迁移） | 只需 **加列迁移**，不需要建 users 表 |
| `App\Models\User` 已是标准 `Authenticatable` | 只需扩 `$fillable` / `casts` / 关系 |
| `routes/web.php` 全部路由**当前无任何中间件**（完全裸奔） | 需整体包 `auth` 组 |
| `bootstrap/app.php` 的 `withMiddleware` 是空的 | 中间件注册点干净，无冲突 |
| `layouts/app.blade.php` 顶栏「管理员」是**硬编码文字**（第 157 行） | 替换为真实用户名 + 登出 |
| `config/database.php` 的 sqlite 连接已有 `busy_timeout` / `journal_mode` / `synchronous` 三个键（值为 null） | **WAL 只是填配置，零代码** |
| `Settings.php` 已有完整本地备份/还原逻辑（`createBackup` / `pruneBackups` / `restoreBackup`），用的是 `copy()` | 可复用，但 `copy()` 在 WAL 下**不安全**，须换 `VACUUM INTO` |
| 测试：**全部 15 个 Feature 测试类都 `use RefreshDatabase`**；`tests/Unit/ExampleTest` 继承 `PHPUnit\Framework\TestCase`（不继承 `Tests\TestCase`） | 可在 `Tests\TestCase::setUp()` 统一 `actingAs`，**一处改动救活全部 14 处 `$this->get()`** |
| 测试中 98 处 `Livewire::test()`（不走路由中间件）+ 14 处 `$this->get()`（走中间件） | 加 auth 后只有那 14 处会 302，靠上一条兜住 |
| `.field-input` / `.field-label` / `.field-help` 已在 `app.css` `@layer components` 定义 | 新表单直接套用，不写新样式 |
| 已有 Docker 三阶段 + entrypoint + 两个 compose + GHCR CI | 全部沿用，仅**追加** |

### 0.1 关键假设的实测验证（设计阶段已跑通，非纸上谈兵）

| 假设 | 验证方式 | 结果 |
|---|---|---|
| 当前测试基线 | `php artisan test` | ✅ **103 passed / 321 assertions**，1.06s |
| SQLite 版本支持 `VACUUM INTO`（需 ≥3.27） | `select sqlite_version()` | ✅ **3.53.3** |
| `VACUUM INTO` 在 WAL 模式下可产出完整快照 | 对真实 `database.sqlite` 实跑 | ✅ 快照 217KB，**21 张表全在** |
| WAL 模式可开启 | `PRAGMA journal_mode=WAL` | ✅ 返回 `wal` |
| PHP 内置 zlib 可用（免装扩展） | `function_exists('gzencode')` | ✅ YES |
| gzip 压缩率是否足以走 GitHub API | 实测压缩 | ✅ **压到 4%**（217KB → 9.2KB）。即使库涨到 100MB 也远低于 API 限额 |

> 验证后已将开发库 `journal_mode` 复位为 `delete`，无 `-wal`/`-shm` 残留，工作区除新增 `docs/` 外无任何改动。

---

## Part A：系统设计

### 1. 实现方案与框架选型

#### 1.1 核心技术难点

| 难点 | 结论 |
|---|---|
| 加认证会不会打破 103 个测试基线 | **不会**——在 `tests/TestCase::setUp()` 统一 `actingAs(User::factory()->create())`。测试文件**一个都不用改**，断言数不变 |
| `must_change_password` 中间件会不会把测试用户全部弹到改密页 | **不会**——迁移 default 设 `false`，只有 entrypoint 建的初始管理员是 `true` |
| SQLite WAL 下热备份数据不全 | 用 `VACUUM INTO`（SQLite 3.27+ 官方一致性快照），**不用 `copy()`** |
| Docker 里没有 cron，定时备份怎么跑 | **独立 `scheduler` 容器**跑 `php artisan schedule:work`，复用同一镜像。不装 cron/supervisor |
| 两个容器同时读写一个 SQLite 文件 | 同一 Docker volume = 同一本地文件系统，POSIX 文件锁有效；WAL + `busy_timeout=5000` 足够。备份侧只读 |
| 异地访问 + HTTPS + 无公网 IP | Cloudflare Tunnel **Token 模式**（无需 cert.pem / config.yml / CLI 登录），对小白最友好 |
| Tunnel 后 Laravel 生成 http 链接导致混合内容 | `trustProxies(at: '*')` + `APP_URL` 设成 https 域名 |
| 备份推 GitHub 又不想装二进制 | **GitHub Contents API + Laravel `Http` facade**，零新依赖，不装 `gh` CLI（省 ~50MB 镜像 + 免登录态） |

#### 1.2 依赖选型与理由（**本次新增 composer 依赖：0 个**）

| 候选 | 决策 | 理由 |
|---|---|---|
| `spatie/laravel-permission` | ❌ **不引入** | 需求明确「2 人平级、不分功能权限」。只需一个 `users.is_admin` 布尔位区分"能否管账号"，引入 RBAC 包属于过度设计，且多 5 张表 |
| `laravel/breeze` / `jetstream` / `fortify` | ❌ **不引入** | Breeze 会覆写 `layouts/`、塞入一整套自己的 Blade + Tailwind 脚手架，与现有 FluxUI + 自定义 `.field-input` 风格**直接冲突**；且会带 Alpine 组件（正是本项目的地雷区）。自建 Login/PasswordChange 两个 Livewire 组件 < 200 行，完全可控 |
| `spatie/laravel-activitylog` | ❌ **不引入** | 自带 morph 多态、batch、自动 diff，远超"固定 6 维度"的需求；且默认对所有模型事件生效，会在 seeder / 迁移里产生噪音日志。**自建 1 表 + 1 helper** 更轻更可控 |
| `spatie/laravel-backup` | ❌ **不引入** | 面向 mysqldump / 多 disk / 通知渠道，本项目只需"复制一个 sqlite 文件推 GitHub"。且它的 zip 依赖与 WAL 快照语义对不上 |
| `gh` CLI（装进镜像） | ❌ **不引入** | 增大镜像、需维护登录态。GitHub Contents API 用 `Http::withToken()` 三行搞定 |
| **Laravel 内置 `auth` guard（session）** | ✅ 采用 | `sessions` 表已存在，`config/auth.php` 默认配置**无需任何修改** |
| **`cloudflare/cloudflared` 官方镜像** | ✅ 采用 | 官方维护、多架构（NAS 的 x86/ARM 都覆盖）、Token 模式零配置文件 |
| **Laravel Scheduler + 独立容器** | ✅ 采用 | `restart: unless-stopped` 天然守护进程，比 `&` 后台进程可靠 |

#### 1.3 架构模式

沿用现有模式，不引入新分层：

```
路由 (routes/web.php)
  └─ 中间件 auth + EnsureAccountUsable
      └─ Livewire 全页组件 (app/Livewire/**)   ← 承担 Controller + ViewModel
          ├─ Eloquent 模型 (app/Models/**)
          ├─ 服务类 (app/Services/**)          ← 仅"有外部 IO / 可复用"的逻辑（BackupService）
          └─ 静态 helper (app/Support/**)      ← 无状态工具（ActivityLogger）
  └─ 传统 Controller 仅用于「非 Livewire 语义」：打印、CSV、登出 POST
Console 命令 (app/Console/Commands/**) ← 被 entrypoint 与 Scheduler 复用
```

**登出为什么用传统 POST Controller 而不是 Livewire 方法**：Livewire 内 `Auth::logout()` + `session()->invalidate()` 会让当前 Livewire 组件的 snapshot checksum 失效，产生 419；用原生 `<form method="POST">` + `@csrf` 最稳，也符合 Laravel 官方做法。

---

### 2. 文件清单

> 图例：🆕 新增　✏️ 改动　⛔️ 明确不动

#### 2.1 数据库迁移

| 文件 | 说明 |
|---|---|
| 🆕 `database/migrations/2026_08_05_000001_add_auth_fields_to_users_table.php` | users 加 4 列 |
| 🆕 `database/migrations/2026_08_05_000002_create_activity_logs_table.php` | 操作日志表 |
| ⛔️ `database/migrations/0001_01_01_000000_create_users_table.php` | **绝对不改**。已部署库靠新迁移平滑升级 |

#### 2.2 模型 / 支撑类

| 文件 | 说明 |
|---|---|
| ✏️ `app/Models/User.php` | `$fillable` 加 `is_admin,is_active,must_change_password,last_login_at`；`casts()` 加 bool/datetime；加 `activityLogs()` hasMany |
| 🆕 `app/Models/ActivityLog.php` | 只读模型：`$fillable`、`casts`、`ACTION_*` 常量、`user()` belongsTo、`scopeFilter()` |
| 🆕 `app/Support/ActivityLogger.php` | 静态 helper（**全项目唯一埋点入口**） |
| 🆕 `app/Services/BackupService.php` | 快照 / 压缩 / 本地保留 / 推 GitHub / 远端保留策略 |

#### 2.3 中间件 / 控制器 / 路由 / 配置

| 文件 | 说明 |
|---|---|
| 🆕 `app/Http/Middleware/EnsureAccountUsable.php` | 合二为一：账号停用踢出 + 强制改密拦截 |
| 🆕 `app/Http/Controllers/AuthController.php` | 仅 `logout()`（POST） |
| ✏️ `bootstrap/app.php` | 注册 `EnsureAccountUsable` 到 web 组 + `trustProxies(at:'*')` |
| ✏️ `routes/web.php` | 全部现有路由包进 `Route::middleware('auth')->group()`；新增 login/logout/password/users/activity-logs/backups 路由 |
| ✏️ `routes/console.php` | `Schedule::command('app:backup')->dailyAt('03:00')->withoutOverlapping()` |
| ✏️ `config/database.php` | sqlite 连接：`busy_timeout` / `journal_mode=WAL` / `synchronous=NORMAL`（走 env，测试可覆盖） |
| ✏️ `config/services.php` | 追加 `backup_github` 配置块 |
| 🆕 `config/backup.php` | 备份专用配置（本地/远端保留份数、路径前缀、开关） |
| ✏️ `config/version.php` | bump → `1.1.0` + `released_at` |
| ⛔️ `config/auth.php` | **无需任何修改**，默认 `web` guard + `eloquent` provider 已满足 |

#### 2.4 Livewire 组件

| 文件 | 说明 | 对应需求 |
|---|---|---|
| 🆕 `app/Livewire/Auth/Login.php` | 登录（含"记住我"，默认勾选） | U-01 |
| 🆕 `app/Livewire/Auth/PasswordChange.php` | 强制改密 + 自助改密（同一组件双场景） | U-02 / U-06 / U-08 |
| 🆕 `app/Livewire/Users.php` | 用户列表 + 停用/启用 | U-07 |
| 🆕 `app/Livewire/UserForm.php` | 创建 / 编辑用户 | U-03 |
| 🆕 `app/Livewire/ActivityLogs.php` | 日志查看（筛选 + 分页 + 导出） | U-05 |
| 🆕 `app/Livewire/Backups.php` | 备份管理页（最近状态 / 手动触发） | B-02 |

**埋点改动（10 个已有组件，每个只在动作方法末尾加 1 行）**：
✏️ `Documents.php`(delete) ✏️ `DocumentForm.php`(save / saveAndPrint / settleStatement) ✏️ `Customers.php`(delete / exportCsv) ✏️ `CustomerForm.php`(save / deleteCustomerFile) ✏️ `Products.php`(delete / exportCsv) ✏️ `ProductForm.php`(save) ✏️ `Orders.php`(delete / exportCsv / advance / revoke) ✏️ `OrderForm.php`(save) ✏️ `Ledger.php`(deleteExpense / deleteConsumption / export×3) ✏️ `Files.php`(deleteCustomerFile / exportCsv)
✏️ `Settings.php`：`createBackup()` 改为委托 `BackupService`（消除 WAL 下 `copy()` 的数据风险）+ 埋点

#### 2.5 视图

| 文件 | 说明 |
|---|---|
| 🆕 `resources/views/layouts/guest.blade.php` | 无侧边栏的居中卡片布局（登录 / 强制改密用） |
| 🆕 `resources/views/livewire/auth/login.blade.php` | **零 `@php`** |
| 🆕 `resources/views/livewire/auth/password-change.blade.php` | **零 `@php`** |
| 🆕 `resources/views/livewire/users/index.blade.php` | **零 `@php`** |
| 🆕 `resources/views/livewire/users/form.blade.php` | **零 `@php`** |
| 🆕 `resources/views/livewire/activity-logs/index.blade.php` | **零 `@php`** |
| 🆕 `resources/views/livewire/backups/index.blade.php` | **零 `@php`** |
| ✏️ `resources/views/layouts/app.blade.php` | ①第 157 行硬编码「管理员」→ `{{ auth()->user()?->name }}`；②加登出 POST 表单；③导航「系统管理」组加"用户管理/操作日志/备份管理"三项。**注意：此文件已有块级 `@php…@endphp`，改动时不得引入行内 `@php(...)`** |

#### 2.6 部署 / 运维

| 文件 | 说明 |
|---|---|
| ✏️ `docker/entrypoint.sh` | 追加：确保 db 文件存在 → migrate → **`app:create-initial-admin`** → storage 权限 |
| ✏️ `docker-compose.yml` | 追加 `scheduler` + `cloudflared` 服务；加 `env_file` |
| ✏️ `docker-compose.pull.yml` | 同上（GHCR 拉取版） |
| 🆕 `deploy/docker-compose.nas.yml` | **可移植模板**，全部用 `${占位变量}`（D-04） |
| 🆕 `deploy/.env.example` | 占位变量清单 + 中文注释 |
| ✏️ `.env.example` | 追加 `ADMIN_* / BACKUP_GITHUB_* / DB_JOURNAL_MODE / TRUSTED_PROXIES` |
| ⛔️ `Dockerfile` | **无需改动**。`gzencode` 靠 PHP 内置 zlib；`pdo_sqlite` 已装；entrypoint 靠 `COPY` 自动带入 |
| ⛔️ `.github/workflows/docker.yml` | 无需改动，多架构构建已就绪 |

#### 2.7 Console 命令

| 文件 | 说明 |
|---|---|
| 🆕 `app/Console/Commands/CreateInitialAdmin.php` | `app:create-initial-admin`，**幂等**（users 表为空才建） |
| 🆕 `app/Console/Commands/BackupDatabase.php` | `app:backup {--manual}` |

#### 2.8 测试（全部新增，不改旧测试）

| 文件 | 说明 |
|---|---|
| ✏️ `tests/TestCase.php` | **唯一的旧测试改动点**：`setUp()` 里默认 `actingAs` |
| 🆕 `tests/Feature/AuthTest.php` | 登录/登出/记住我/未登录跳转/停用拦截/强制改密 |
| 🆕 `tests/Feature/UserManagementTest.php` | 建号/停用/启用/非管理员不可管号/自助改密 |
| 🆕 `tests/Feature/ActivityLogTest.php` | 各切点是否落日志、筛选分页、快照字段 |
| 🆕 `tests/Feature/BackupTest.php` | VACUUM INTO 快照有效性、gzip、GitHub 推送（`Http::fake()`）、失败落日志 |

#### 2.9 文档

| 文件 | 说明 |
|---|---|
| ✏️ `NAS-DEPLOY-GUIDE.md` | 重写为**绿联 DX4600 / UGOS GUI 点击式**全流程（DOC-01） |
| 🆕 `docs/排障手册.md` | 常见故障 → 症状 → GUI 操作步骤（DOC-02） |
| ✏️ `使用操作指南.md` | 追加「二十、v1.1.0 版本更新说明」+ 登录/改密/日志/备份章节 |
| ✏️ `README.md` | 部署入口指向新文档 |
| 🆕 `docs/system_design.md` | 本文件 |

---

### 3. 数据结构

#### 3.1 `users` 表增量（新迁移，不动原表定义）

```
Schema::table('users', function (Blueprint $table) {
    $table->boolean('is_admin')->default(false)->after('password');
    $table->boolean('is_active')->default(true)->after('is_admin');
    $table->boolean('must_change_password')->default(false)->after('is_active');
    $table->timestamp('last_login_at')->nullable()->after('must_change_password');
});
Schema::table('users', fn (Blueprint $t) => $t->index(['is_active'], 'users_is_active_index'));
```

| 字段 | 类型 | 默认 | 说明 |
|---|---|---|---|
| `is_admin` | boolean | `false` | 仅控制"能否管理账号"，**不是业务功能权限** |
| `is_active` | boolean | `true` | 停用后无法登录，已登录会话下一次请求被踢出（U-07） |
| `must_change_password` | boolean | **`false`** | ⚠️ **默认必须是 false**，否则 `UserFactory` 造出的测试用户会被中间件全部弹到改密页，103 个测试当场全红 |
| `last_login_at` | timestamp null | null | 用户列表展示用 |

`down()`：`dropColumn(['is_admin','is_active','must_change_password','last_login_at'])`（SQLite 3.35+ 支持，Laravel 会自动处理重建）。

**与现有表的关系**：`users` 与业务表（documents / customers / orders / products / …）**不建立外键**。理由——v1.0.x 的存量数据没有归属人，加 `created_by` 会造成大量 nullable 冗余且无实际用途（2 人平级、不做数据隔离）。**"谁干了什么"完全由 `activity_logs` 承载**，这是本设计的关键取舍。

#### 3.2 `activity_logs` 表（新建）

```
Schema::create('activity_logs', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
    $table->string('user_name', 120)->nullable();      // 快照
    $table->string('action', 40);
    $table->string('subject_type', 60)->nullable();
    $table->unsignedBigInteger('subject_id')->nullable();
    $table->string('subject_label', 191)->nullable();  // 快照
    $table->string('description', 255)->nullable();
    $table->string('ip_address', 45)->nullable();
    $table->timestamp('created_at')->nullable()->index();

    $table->index(['user_id', 'created_at']);
    $table->index(['action', 'created_at']);
    $table->index(['subject_type', 'subject_id']);
});
```

| 字段 | 类型 | 可空 | 说明 |
|---|---|---|---|
| `id` | bigint PK | 否 | |
| `user_id` | bigint FK→users.id | 是 | `nullOnDelete`：用户被删，日志仍在（**永久保留**要求） |
| `user_name` | string(120) | 是 | **快照**。用户改名/删号后日志依然可读 |
| `action` | string(40) | 否 | 见 3.3 动作字典 |
| `subject_type` | string(60) | 是 | `document` / `customer` / `order` / `product` / `user` / `file` / `ledger` / `backup` / `system`。**存业务短名，不存 FQCN**（避免命名空间改名后日志失效） |
| `subject_id` | bigint | 是 | **不加外键**——对象删除后日志要保留 id 痕迹 |
| `subject_label` | string(191) | 是 | **快照**（`doc_no`、客户名、订单号）。对象被删后页面仍能显示"删除了合同 HT-2026-001" |
| `description` | string(255) | 是 | 人话描述，如"导出产品库 CSV（38 条）" |
| `ip_address` | string(45) | 是 | 兼容 IPv6 |
| `created_at` | timestamp | 是 | ⚠️ **只有 created_at，没有 updated_at**。日志不可变，模型设 `public $timestamps = false` + 手工写入 `created_at` |

**为什么不建 `backup_runs` 表**：B-01「状态可查」/ B-02「最近备份时间」完全可由 `activity_logs where action like 'backup_%' order by created_at desc limit 1` 满足，且天然符合"永久保留"。少一张表、少一个模型、少一份工程师心智负担。

#### 3.3 动作字典（`ActivityLog::ACTION_*` 常量，**唯一真源**）

| 常量 | 值 | 中文（页面展示） | 触发点 |
|---|---|---|---|
| `ACTION_LOGIN` | `login` | 登录 | `Auth\Login::submit()` 成功后 |
| `ACTION_LOGOUT` | `logout` | 登出 | `AuthController::logout()` **注销前** |
| `ACTION_LOGIN_FAILED` | `login_failed` | 登录失败 | `Auth\Login::submit()` 失败（user_id=null，label=邮箱） |
| `ACTION_CREATE` | `create` | 创建 | 各 `*Form::save()` 且为新建 |
| `ACTION_UPDATE` | `update` | 修改 | 各 `*Form::save()` 且为编辑 |
| `ACTION_DELETE` | `delete` | 删除 | 各列表 `delete()` |
| `ACTION_EXPORT` | `export` | 导出 | 各 `export*Csv()` |
| `ACTION_PASSWORD_CHANGED` | `password_changed` | 修改密码 | `Auth\PasswordChange::submit()` |
| `ACTION_USER_CREATED` | `user_created` | 新建账号 | `UserForm::save()` 新建 |
| `ACTION_USER_UPDATED` | `user_updated` | 修改账号 | `UserForm::save()` 编辑 |
| `ACTION_USER_DISABLED` | `user_disabled` | 停用账号 | `Users::toggleActive()` |
| `ACTION_USER_ENABLED` | `user_enabled` | 启用账号 | `Users::toggleActive()` |
| `ACTION_BACKUP_SUCCEEDED` | `backup_succeeded` | 备份成功 | `BackupDatabase` 命令 |
| `ACTION_BACKUP_FAILED` | `backup_failed` | 备份失败 | `BackupDatabase` 命令 catch |

> 中文映射放 `ActivityLog::actionLabels(): array`，**视图里只调 `$log->action_label` 访问器，不在 blade 里写 match/if 链**（避免 blade 复杂度与 `@php` 诱惑）。

---

### 4. 接口 / 调用流程

#### 4.1 登录与会话（含"记住我"）— U-01

```
浏览器 GET /login
  → guest 中间件放行（已登录则 redirect '/'）
  → Livewire Auth\Login 渲染（layouts.guest）
     视图：原生 <input type="email" class="field-input" wire:model="email" value="{{ $email }}">
           原生 <input type="password" class="field-input" wire:model="password">
           原生 <input type="checkbox" wire:model="remember" @checked($remember)>   ← 默认 true

用户点「登录」 → Livewire submit()
  1. validate: email required|email, password required|string
  2. RateLimiter::tooManyAttempts("login:{ip}:{email}", 5)  → 超限 addError 并 return（防爆破）
  3. Auth::attempt(['email'=>…, 'password'=>…, 'is_active'=>true], $this->remember)
         ↑ 关键：把 is_active=true 直接塞进 attempt 凭据，停用账号在认证层就被拒，无需额外查询
  4a. 失败 → RateLimiter::hit() → ActivityLogger::log(LOGIN_FAILED, subject:'user', label:$email)
            → addError('email', '邮箱或密码不正确，或账号已被停用')
  4b. 成功 → RateLimiter::clear()
            → session()->regenerate()            ← 防会话固定攻击
            → $user->forceFill(['last_login_at' => now()])->saveQuietly()
            → ActivityLogger::log(LOGIN)
            → $user->must_change_password ? redirect()->route('password.change')
                                          : redirect()->intended(route('dashboard'))
```

- **remember 时长**：`remember_token` cookie 由 Laravel 管理，默认 5 年。`SESSION_LIFETIME` 保持 120 分钟不动——remember cookie 会在 session 过期后自动重新认证。
- **登出**：`<form method="POST" action="{{ route('logout') }}">@csrf<button>退出</button></form>` → `AuthController::logout()` → **先** `ActivityLogger::log(LOGOUT)`（此时 `Auth::user()` 还在）→ `Auth::logout()` → `session()->invalidate()` → `session()->regenerateToken()` → `redirect()->route('login')`。

#### 4.2 路由保护中间件

`routes/web.php` 结构：

```
// —— 公开 ——
Route::middleware('guest')->group(function () {
    Route::get('/login', Auth\Login::class)->name('login');
});
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')->name('logout');

// —— 强制改密页：要 auth，但不能被 EnsureAccountUsable 二次拦截（否则死循环）——
Route::middleware('auth')->group(function () {
    Route::get('/password/change', Auth\PasswordChange::class)->name('password.change');
});

// —— 全部业务路由 ——
Route::middleware(['auth', 'account.usable'])->group(function () {
    …… v1.0.2 现有全部 22 条路由原样搬进来（一行不改）……

    // 新增
    Route::get('/users',              Users::class)->name('users.index');
    Route::get('/users/create',       UserForm::class)->name('users.create');
    Route::get('/users/{id}/edit',    UserForm::class)->name('users.edit');
    Route::get('/activity-logs',      ActivityLogs::class)->name('activity-logs.index');
    Route::get('/backups',            Backups::class)->name('backups.index');
});
```

`bootstrap/app.php`：

```
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: '*');                                  // Cloudflare Tunnel 必需
    $middleware->alias(['account.usable' => EnsureAccountUsable::class]);
    $middleware->redirectGuestsTo(fn () => route('login'));
})
```

`EnsureAccountUsable::handle()` 逻辑（**注意防死循环 + 防 `route()` 空参**）：

```
$user = $request->user();
if (! $user) return $next($request);                       // 交给 auth 中间件

if (! $user->is_active) {                                   // 在线期间被停用
    Auth::logout(); session invalidate + regenerateToken;
    return redirect()->route('login')->withErrors(['email' => '账号已被停用，请联系管理员']);
}

if ($user->must_change_password && ! $request->routeIs('password.change', 'logout')) {
    return redirect()->route('password.change');
}

return $next($request);
```

> ⚠️ 该中间件**只挂在业务路由组**上，不挂 `password.change` 与 `logout`，双保险防重定向死循环。
> ⚠️ `/up` 健康检查路由（`bootstrap/app.php` 的 `health: '/up'`）**保持公开**，compose healthcheck 依赖它。

#### 4.3 操作日志埋点

**唯一入口 `App\Support\ActivityLogger`**（静态、无状态、失败静默）：

```
ActivityLogger::log(
    string $action,
    ?string $subjectType = null,
    ?int    $subjectId   = null,
    ?string $subjectLabel= null,
    ?string $description = null,
): void
```

内部行为：
1. `$user = Auth::user();`（**可能为 null** — CLI / 定时任务场景，必须容忍）
2. 组装 `user_id`、`user_name = $user?->name ?? '系统'`、`ip_address = request()->ip()`（CLI 下 `Request::ip()` 返回 null，用 `try/catch` 兜住）
3. `created_at = now()`
4. 整体包 `try { ActivityLog::create(...) } catch (\Throwable $e) { report($e); }`
   → **日志写失败绝不能让业务动作 500**。这是硬约束。

配套便捷方法（减少调用点噪音）：
- `ActivityLogger::created(Model $m, string $type, string $label)` → 内部 `log(ACTION_CREATE, …)`
- `ActivityLogger::updated(...)` / `ActivityLogger::deleted(...)`
- `ActivityLogger::exported(string $type, string $desc)`

**为什么不用 Model Observer 自动埋点**：
① 登录/登出/导出**不是模型事件**，仍要手写，会造成"两套机制"；
② Observer 会在 seeder、迁移、测试 fixture 里疯狂写日志，污染数据且拖慢 103 个测试；
③ 本项目切点数量固定且已枚举完毕（下表 24 处），显式调用可读性与可控性更高。

**埋点清单（工程师照抄即可）**：

| 组件 · 方法 | action | subject_type | label 取值 |
|---|---|---|---|
| `Auth\Login::submit` 成功 | login | user | `$user->name` |
| `Auth\Login::submit` 失败 | login_failed | user | 输入的邮箱 |
| `AuthController::logout` | logout | user | `$user->name` |
| `Auth\PasswordChange::submit` | password_changed | user | `$user->name` |
| `DocumentForm::save` / `saveAndPrint` | create/update | document | `$doc->doc_no` |
| `DocumentForm::settleStatement` | update | document | `$doc->doc_no`（desc:"对账单结款"） |
| `Documents::delete` | delete | document | 删除前取 `doc_no` |
| `CustomerForm::save` | create/update | customer | `$customer->name` |
| `Customers::delete` | delete | customer | 删除前取 `name` |
| `Customers::exportCsv` | export | customer | desc:"导出客户 CSV（N 条）" |
| `ProductForm::save` | create/update | product | `$product->name` |
| `Products::delete` / `exportCsv` | delete/export | product | 同上 |
| `OrderForm::save` | create/update | order | `$order->order_no` |
| `Orders::delete` / `exportCsv` | delete/export | order | 同上 |
| `Orders::advance` / `revoke` | update | order | desc:"推进到 X" / "退回到 X" |
| `Ledger::deleteExpense` / `deleteConsumption` | delete | ledger | 记录摘要 |
| `Ledger::exportSalesCsv` / `exportExpenseCsv` / `exportConsumptionCsv` | export | ledger | desc 区分三种 |
| `Files::deleteCustomerFile` / `CustomerForm::deleteCustomerFile` | delete | file | 文件名 |
| `Files::exportCsv` | export | file | — |
| `UserForm::save` | user_created/user_updated | user | 目标用户名 |
| `Users::toggleActive` | user_disabled/user_enabled | user | 目标用户名 |
| `Settings::createBackup` / `BackupDatabase` | backup_succeeded/failed | backup | 备份文件名 |

⚠️ **删除类埋点必须"先取快照、后删除"**，否则 `$model->name` 拿不到。

**日志查看页 U-05**（`ActivityLogs` 组件）：
- 筛选：`$filterUser`(下拉 users) / `$filterAction`(下拉字典) / `$dateFrom` / `$dateTo` / `$search`(匹配 subject_label + description)
- 所有筛选属性都写 `updating*(){ $this->resetPage(); }`（沿用 `Products.php` 现有模式）
- `->latest('created_at')->paginate(30)`
- 视图用 `<select class="field-input">` 原生控件 + `@selected(...)` 保证 SSR

#### 4.4 首次初始化流程（D-02 / U-02）

`docker/entrypoint.sh`（在现有脚本基础上**插入 2 步**，其余不动）：

```
cd /var/www/html
mkdir -p storage/framework/{cache,sessions,views,testing} storage/app/public storage/logs storage/backups
chown -R www-data:www-data storage

# 【新增】确保 SQLite 文件存在（位于 storage/database，与 migrations 目录分离）
mkdir -p storage/database
[ -f storage/database/database.sqlite ] || (touch storage/database/database.sqlite && chown www-data:www-data storage/database/database.sqlite)

php artisan migrate --force

# 【新增】幂等建初始管理员
php artisan app:create-initial-admin

php artisan storage:link || true
php artisan app:install-pdf-font || true
chown -R www-data:www-data storage bootstrap/cache database
exec apache2-foreground
```

`app:create-initial-admin` 命令逻辑（**幂等判据 = users 表是否为空**）：

```
if (User::query()->exists()) {
    $this->info('已存在用户，跳过初始管理员创建。');
    return self::SUCCESS;
}

$email = env('ADMIN_EMAIL', 'admin@docflow.local');
$pwd   = env('ADMIN_PASSWORD', 'ChangeMe@2026'); // 内置兜底，仅当 .env 未设置时生效

User::create([
    'name' => env('ADMIN_NAME', '管理员'),
    'email' => $email,
    'password' => $pwd,                 // User::casts() 里 'password'=>'hashed'，自动加密
    'is_admin' => true,
    'is_active' => true,
    'must_change_password' => true,     // ← 强制首登改密
]);

$this->warn("========================================");
$this->warn(" 初始管理员已创建，请立即登录并修改密码");
$this->warn("   账号：{$email}");
$this->warn("   密码：{$pwd}");
$this->warn("========================================");
```

> 初始密码取自部署者设置的 `ADMIN_PASSWORD`，命令行会回显一次并在 `docker logs u-plating-docflow` 中可见（容器名为遗留部署标识）；请在初始化后立即改密。
> 首登被 `EnsureAccountUsable` 弹到 `/password/change`，改密成功后 `must_change_password=false`。

**强制改密页（U-02 / U-06 / U-08）**：
- 校验：`current_password`（`Hash::check`）、`password`（`min:8` + `confirmed` + `Rules\Password::min(8)->letters()->numbers()`）、`password_confirmation`
- U-08 密码强度提示：**纯前端 CSS/JS 不做**，改为**服务端规则文案 + 实时 `wire:model.blur` 校验回显**，避免引入 Alpine `x-data` 复杂表达式（规避 `@js()` 单引号地雷）
- 成功后：`$user->update(['password'=>…, 'must_change_password'=>false])` → `Auth::logoutOtherDevices()` 可选 → 埋点 → redirect dashboard

#### 4.5 备份命令流程（B-01 / B-02 / B-03）

```
【触发】① Scheduler 每日 03:00  → php artisan app:backup
        ② 备份管理页「立即备份」 → Backups::runNow() → Artisan::call('app:backup', ['--manual'=>true])

【BackupService::run(bool $manual): array】
 1. 快照（WAL 安全）
    $dest = storage_path('backups/backup_'.now()->format('Ymd_His').'.sqlite');
    DB::statement("VACUUM INTO '{$dest}'");
       ↑ 关键：SQLite 官方一致性热备份。绝不用 copy()——WAL 模式下 -wal 里的未 checkpoint 数据会丢
 2. 压缩
    file_put_contents($dest.'.gz', gzencode(file_get_contents($dest), 9));  unlink($dest);
 3. 本地保留策略
    pruneLocal(config('backup.keep_local', 20));   // 复用 Settings.php 现有 prune 思路
 4. 远端推送（config('backup.github.token') 为空则跳过，标记 skipped）
    a. path = "backups/{prefix}/backup_Ymd_His.sqlite.gz"
    b. GET  https://api.github.com/repos/{owner}/{repo}/contents/{path}
            → 200 取 sha（覆盖用）；404 视为新建（不报错）
    c. PUT  https://api.github.com/repos/{owner}/{repo}/contents/{path}
            body: { message, content: base64_encode(gz), branch, sha? }
            Http::withToken($token)->withHeaders(['Accept'=>'application/vnd.github+json'])
                ->timeout(120)->retry(2, 3000)
 5. 远端保留策略（B-03）
    列出 contents 目录 → 按文件名日期排序 → 超出 keep_remote(默认 30) 的调 DELETE contents
 6. ActivityLogger::log(BACKUP_SUCCEEDED, 'backup', null, basename($file),
        "本地已存；GitHub：{$repo}/{$path}")
    异常 → catch → ActivityLogger::log(BACKUP_FAILED, …, $e->getMessage()) → 重新抛给命令（退出码 1）
```

**备份管理页 B-02** 数据来源（不查任何新表）：
- 最近成功：`ActivityLog::where('action','backup_succeeded')->latest('created_at')->first()`
- 最近失败：同理 `backup_failed`
- 本地文件列表：扫 `storage/backups/*.sqlite.gz`（复用 `Settings::refreshBackups()` 的实现）
- 「立即备份」按钮：`wire:click="runNow"` + `wire:loading` 文案（备份耗时数秒）

**GitHub Token 配置**：Fine-grained PAT，仅授权目标私有仓库的 `Contents: Read and write` 一项权限。文档给 GUI 截图级步骤。

#### 4.6 Cloudflare Tunnel 接入（D-03 / D-05）

```
【Cloudflare 侧（全 GUI，零命令行）】
 1. dash.cloudflare.com → Zero Trust → Networks → Tunnels → Create a tunnel
 2. 选 "Cloudflared" → 起名 docflow-nas → Save
 3. 在 "Install and run a connector" 页面直接复制那串 Token（eyJhIjoi… 很长）
 4. Public Hostname 标签页 → Add a public hostname
       Subdomain: docflow      Domain: 你的域名
       Type: HTTP              URL: app:80        ← 注意是容器服务名，不是 localhost
 5. Save

【NAS 侧】
 把 Token 粘进 deploy/.env 的 CF_TUNNEL_TOKEN=，重启堆栈即可。
```

compose 追加服务：

```yaml
  cloudflared:
    image: cloudflare/cloudflared:latest
    container_name: u-plating-tunnel
    command: tunnel --no-autoupdate run --token ${CF_TUNNEL_TOKEN}
    restart: unless-stopped
    depends_on:
      - app
```

**Laravel 侧必须配合的两件事（否则登录后会重定向循环 / 混合内容）**：
1. `APP_URL=https://docflow.你的域名`
2. `bootstrap/app.php` → `$middleware->trustProxies(at: '*');`
   （Tunnel 到 app 是明文 HTTP，靠 `X-Forwarded-Proto: https` 头告诉 Laravel 真实协议）

**D-05 域名绑定**：文档说明「域名需先托管在 Cloudflare（改 NS）；若没有域名，可用 Tunnel 自带的 `*.trycloudflare.com` 临时地址做验证，但**重启会变**，不适合长期」。

#### 4.7 完整 compose 拓扑（D-01 / D-04）

```
┌────────────────────── docker compose stack ──────────────────────┐
│                                                                  │
│  cloudflared ──(http://app:80)──► app (php:8.4-apache-bookworm)  │
│  (出站长连接，                    ├─ vol db-data     → /database │
│   无需开放端口)                    └─ vol storage-data → /storage │
│                                          ▲                       │
│  scheduler (同一镜像)                     │ 共享同两个卷           │
│  command: php artisan schedule:work ─────┘                       │
│                                                                  │
│  宿主端口 8080:80 保留（内网直连备用 / Tunnel 故障时的后路）        │
└──────────────────────────────────────────────────────────────────┘
```

---

### 5. 数据结构与接口（类图）

```mermaid
classDiagram
    class User {
        +int id
        +string name
        +string email
        +string password
        +bool is_admin
        +bool is_active
        +bool must_change_password
        +Carbon last_login_at
        +string remember_token
        +casts() array
        +activityLogs() HasMany
        +scopeActive(q) Builder
    }

    class ActivityLog {
        +int id
        +int user_id
        +string user_name
        +string action
        +string subject_type
        +int subject_id
        +string subject_label
        +string description
        +string ip_address
        +Carbon created_at
        +bool timestamps = false
        +user() BelongsTo
        +getActionLabelAttribute() string
        +actionLabels()$ array
        +scopeFilter(q, filters) Builder
    }

    class ActivityLogger {
        +log(action, type, id, label, desc)$ void
        +created(model, type, label)$ void
        +updated(model, type, label)$ void
        +deleted(type, id, label)$ void
        +exported(type, desc)$ void
        -context()$ array
    }

    class BackupService {
        -string backupDir
        +run(bool manual) array
        +snapshot() string
        +compress(path) string
        +pushToGitHub(gzPath) array
        +pruneLocal(keep) int
        +pruneRemote(keep) int
        +listLocal() array
        +lastStatus() array
        -githubRequest(method, path, body) Response
    }

    class EnsureAccountUsable {
        +handle(request, next) Response
    }

    class AuthController {
        +logout(request) RedirectResponse
    }

    class Login {
        +string email
        +string password
        +bool remember = true
        +submit() Redirector
        -throttleKey() string
        +render() View
    }

    class PasswordChange {
        +string current_password
        +string password
        +string password_confirmation
        +bool forced
        +mount() void
        +submit() Redirector
        +render() View
    }

    class Users {
        +string search
        +string filterStatus
        +toggleActive(int id) void
        +render() View
    }

    class UserForm {
        +int id
        +string name
        +string email
        +string password
        +bool is_admin
        +bool is_active
        +mount(id) void
        +save() Redirector
        +render() View
    }

    class ActivityLogsPage {
        +string filterUser
        +string filterAction
        +string dateFrom
        +string dateTo
        +string search
        +updatingFilterUser() void
        +exportCsv() StreamedResponse
        +render() View
    }

    class BackupsPage {
        +array localBackups
        +array lastSuccess
        +array lastFailure
        +mount() void
        +runNow() void
        +downloadBackup(file) Response
        +render() View
    }

    class BackupDatabase {
        +string signature = "app:backup {--manual}"
        +handle(BackupService) int
    }

    class CreateInitialAdmin {
        +string signature = "app:create-initial-admin"
        +handle() int
    }

    User "1" --> "0..*" ActivityLog : user_id (nullOnDelete)
    ActivityLogger ..> ActivityLog : creates
    ActivityLogger ..> User : reads Auth::user()
    Login ..> ActivityLogger : login / login_failed
    Login ..> User : Auth::attempt
    AuthController ..> ActivityLogger : logout
    PasswordChange ..> User : update password
    PasswordChange ..> ActivityLogger : password_changed
    Users ..> User : list / toggle
    Users ..> ActivityLogger : user_enabled / user_disabled
    UserForm ..> User : create / update
    UserForm ..> ActivityLogger : user_created / user_updated
    ActivityLogsPage ..> ActivityLog : query + paginate
    BackupsPage ..> BackupService : runNow / listLocal
    BackupsPage ..> ActivityLog : lastStatus
    BackupDatabase ..> BackupService : run
    BackupDatabase ..> ActivityLogger : backup_succeeded / failed
    CreateInitialAdmin ..> User : first admin
    EnsureAccountUsable ..> User : is_active / must_change_password
```

---

### 6. 程序调用流程（时序图）

```mermaid
sequenceDiagram
    autonumber
    participant U as 浏览器(Windows)
    participant CF as cloudflared
    participant M as auth + EnsureAccountUsable
    participant L as Auth\Login
    participant A as Auth Guard
    participant DB as SQLite(WAL)
    participant LG as ActivityLogger
    participant S as scheduler 容器
    participant BS as BackupService
    participant GH as GitHub Contents API

    Note over U,DB: ① 首次启动初始化（entrypoint，无需任何命令）
    S->>DB: php artisan migrate --force
    S->>DB: app:create-initial-admin（users 为空才建）
    DB-->>S: admin@docflow.local / must_change_password=true

    Note over U,DB: ② 登录（U-01）
    U->>CF: GET https://docflow.域名/
    CF->>M: HTTP /  (X-Forwarded-Proto: https)
    M-->>U: 302 → /login（redirectGuestsTo）
    U->>L: GET /login → layouts.guest 渲染
    U->>L: submit(email, password, remember=true)
    L->>L: RateLimiter 检查 login:{ip}:{email}
    L->>A: Auth::attempt([email,password,is_active=1], remember)
    A->>DB: select users where email & is_active
    DB-->>A: user
    A-->>L: true
    L->>L: session()->regenerate()
    L->>DB: saveQuietly(last_login_at=now)
    L->>LG: log(LOGIN, user, id, name)
    LG->>DB: insert activity_logs
    L-->>U: 302 → /password/change（must_change_password=true）

    Note over U,DB: ③ 强制改密（U-02）
    U->>M: GET /password/change
    M->>M: routeIs('password.change') → 放行（防死循环）
    U->>L: submit(current, new, confirm)
    L->>DB: update password, must_change_password=false
    L->>LG: log(PASSWORD_CHANGED)
    L-->>U: 302 → /（dashboard）

    Note over U,DB: ④ 业务操作埋点（U-04，以删除单据为例）
    U->>M: Livewire call Documents::delete(id)
    M->>M: auth ✓ / is_active ✓ / must_change_password ✗ → 放行
    U->>DB: 先取快照 doc_no
    U->>DB: delete document
    U->>LG: log(DELETE, 'document', id, doc_no)
    LG->>DB: insert activity_logs
    Note right of LG: 写日志异常被 try/catch 吞掉<br/>绝不让业务动作 500

    Note over S,GH: ⑤ 每日 03:00 自动备份（B-01）
    S->>BS: schedule:work 触发 app:backup
    BS->>DB: VACUUM INTO storage/backups/backup_*.sqlite
    DB-->>BS: 一致性快照（WAL 安全）
    BS->>BS: gzencode → .sqlite.gz，删除未压缩文件
    BS->>BS: pruneLocal(keep_local=20)
    BS->>GH: GET /repos/{o}/{r}/contents/{path} （取 sha，404 视为新建）
    GH-->>BS: 404 / {sha}
    BS->>GH: PUT /repos/{o}/{r}/contents/{path} {message, content:base64, sha?}
    GH-->>BS: 201 Created
    BS->>GH: 列目录 + DELETE 超出 keep_remote=30 的旧文件（B-03）
    BS->>LG: log(BACKUP_SUCCEEDED, 'backup', null, 文件名)
    LG->>DB: insert activity_logs

    Note over U,DB: ⑥ 备份管理页查状态（B-02，不查新表）
    U->>DB: ActivityLog where action like 'backup_%' latest
    DB-->>U: 最近成功时间 / 最近失败原因
    U->>BS: 点「立即备份」→ Artisan::call('app:backup', ['--manual'=>true])

    Note over U,DB: ⑦ 在线期间被停用（U-07）
    U->>M: 任意后续请求
    M->>DB: $request->user()->is_active
    DB-->>M: false
    M->>M: Auth::logout() + session invalidate
    M-->>U: 302 → /login（"账号已被停用"）

    Note over U,DB: ⑧ 登出（U-01）
    U->>M: POST /logout (@csrf)
    M->>LG: log(LOGOUT)  ← 必须在 logout() 之前
    M->>A: Auth::logout() + invalidate + regenerateToken
    M-->>U: 302 → /login
```

---

### 7. Anything UNCLEAR（待明确事项）

绝大多数已在需求基线中拍板，仅剩 4 项需要主理人一句话确认（**均有我给的默认值，不确认也能开工**）：

| # | 事项 | 我的默认值（工程师照此实现） |
|---|---|---|
| Q1 | GitHub 备份仓库的 `owner/repo` 与分支 | 默认 `your-org/docflow-backup`，分支 `main`。**需主理人先在 GitHub 建好这个私有空仓 + 生成 Fine-grained PAT**，否则备份会被标记为 skipped（不报错、不阻塞） |
| Q2 | 备份保留份数 | 本地 20 份、GitHub 30 份（约一个月）。可在 `config/backup.php` 改 |
| Q3 | 初始管理员的邮箱/密码 | 邮箱 `admin@docflow.local`（假域名，本系统不发验证邮件，只当登录名用）；初始密码由 `.env` 的 `ADMIN_PASSWORD` 自行设置，登录后强制改密 |
| Q4 | 第二个员工账号是"管理员建"还是"邀请链接" | **默认走"管理员直接建号并当场设初始密码"**（U-03）。邀请链接需要发邮件，而当前 `MAIL_MAILER=log`（未配 SMTP），链路不通，**不建议在 v1.1.0 做** |

**已明确排除的非目标**（写在这里防止工程师自行发挥）：
- ❌ 不做功能级权限矩阵 / 不做数据隔离（两人共享全部业务数据）
- ❌ 不给业务表加 `created_by`（归属信息由 activity_logs 承载）
- ❌ 不迁 MySQL / 不引 Redis / 不做队列 worker
- ❌ 不做邮箱验证、忘记密码找回（2 人内部系统，管理员可直接重置）
- ❌ 不做日志自动清理（需求：**永久保留**）

---

## Part B：任务分解

### 8. 依赖包列表

```bash
# ✅ 本次新增 composer 依赖：0 个
# ✅ 本次新增 npm 依赖：0 个
#
# 全部能力均由现有依赖提供：
#   laravel/framework ^12   → Auth guard / RateLimiter / Http client / Scheduler / Console
#   livewire/livewire ^4.3  → 全部新页面
#   livewire/flux ^2.15     → 仅用 flux:icon（免费版可用）
#   php ext-zlib（内置）     → gzencode 压缩备份
#   php ext-pdo_sqlite       → VACUUM INTO（Dockerfile 已装）
```

**运行时新增的容器镜像（非 composer 依赖）**：

```yaml
cloudflare/cloudflared:latest   # 官方 Tunnel 连接器，多架构（amd64/arm64），仅出站连接
```

**唯一需要外部准备的东西**（非代码依赖，主理人操作）：
1. GitHub 私有备份仓库 + Fine-grained PAT（`Contents: Read and write`）
2. Cloudflare 账号 + 一个托管在 CF 的域名 + Tunnel Token

---

### 9. 任务列表（有序、含依赖）

> 共 **5 个任务**。T03 与 T04 无相互依赖，可并行。

---

#### **T01 · 数据底座与基础设施** `P0` `依赖：无`

**目标**：把"多用户 + 日志"的数据与配置地基铺好，并**用一处改动保住 103 个测试基线**。做完这一步后，`php artisan test` 必须仍是 103/321 全绿。

**涉及文件**：
- 🆕 `database/migrations/2026_08_05_000001_add_auth_fields_to_users_table.php`
- 🆕 `database/migrations/2026_08_05_000002_create_activity_logs_table.php`
- 🆕 `app/Models/ActivityLog.php`
- 🆕 `app/Support/ActivityLogger.php`
- 🆕 `config/backup.php`
- ✏️ `app/Models/User.php`
- ✏️ `config/database.php`（sqlite：`journal_mode` / `busy_timeout` / `synchronous` 走 env）
- ✏️ `config/services.php`（追加 `backup_github` 块）
- ✏️ `config/version.php`（→ `1.1.0`，`released_at` 更新）
- ✏️ `.env.example`（追加 ADMIN_* / BACKUP_GITHUB_* / DB_JOURNAL_MODE / TRUSTED_PROXIES）
- ✏️ `tests/TestCase.php`（**核心**：`setUp()` 默认 `actingAs`）

**关键实现点**：
1. `tests/TestCase.php`：
   ```
   protected function setUp(): void {
       parent::setUp();
       if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
           $this->actingAs(User::factory()->create(['is_admin' => true]));
       }
   }
   ```
   （`tests/Unit/ExampleTest` 继承的是 `PHPUnit\Framework\TestCase`，不受影响）
2. `must_change_password` 迁移 default **必须是 false**。
3. `config/database.php` 用 env 包一层：`'journal_mode' => env('DB_JOURNAL_MODE', 'WAL')`。若 `:memory:` 测试出现异常，在 `phpunit.xml` 加 `<env name="DB_JOURNAL_MODE" value="MEMORY"/>` 即可（**先跑一遍，不报错就不加**）。
4. `ActivityLog` 模型：`public $timestamps = false;`，`$fillable` 含 `created_at`。
5. `ActivityLogger::log()` 全程 `try/catch + report()`，**任何异常都不得冒泡**。

**验收**：`composer test` → 103 tests / 321 assertions 全绿；`php artisan migrate:fresh` 无错；`PRAGMA journal_mode` 返回 `wal`。

---

#### **T02 · 认证与访问控制** `P0` `依赖：T01`

**目标**：全站上锁，登录/登出/强制改密闭环，且不破坏任何现有页面。

**涉及文件**：
- 🆕 `app/Http/Middleware/EnsureAccountUsable.php`
- 🆕 `app/Http/Controllers/AuthController.php`
- 🆕 `app/Livewire/Auth/Login.php`
- 🆕 `app/Livewire/Auth/PasswordChange.php`
- 🆕 `resources/views/layouts/guest.blade.php`
- 🆕 `resources/views/livewire/auth/login.blade.php`
- 🆕 `resources/views/livewire/auth/password-change.blade.php`
- 🆕 `app/Console/Commands/CreateInitialAdmin.php`
- ✏️ `bootstrap/app.php`（alias + trustProxies + redirectGuestsTo）
- ✏️ `routes/web.php`（现有 22 条路由整体包 `['auth','account.usable']` 组）
- ✏️ `resources/views/layouts/app.blade.php`（真实用户名 + 登出表单）
- 🆕 `tests/Feature/AuthTest.php`

**关键实现点**：
1. 路由改造**只加 `Route::middleware([...])->group(function () { ... });` 外壳，组内 22 条一个字符都不改**（降低回归风险）。
2. `layouts/app.blade.php` 改动约束：该文件**已有块级 `@php…@endphp`**（第 53、79、94 行），本次改动**只允许删/改，不允许新增任何 `@php`，更不允许出现行内 `@php(...)`**。
3. 登录视图 SSR 必须完整：`value="{{ $email }}"`、`@checked($remember)`。
4. `CreateInitialAdmin` 幂等 + 明文密码打印到 stdout。
5. `AuthTest` 至少覆盖：未登录 302→/login、登录成功、密码错、停用账号不能登录、在线被停用踢出、must_change_password 拦截、改密后放行、登出、`/up` 仍公开。

**验收**：`php artisan test` 全绿（103 + AuthTest 新增）；浏览器手测登录→强制改密→进 dashboard 通路。

---

#### **T03 · 用户管理 + 操作日志（页面与埋点）** `P0` `依赖：T01, T02`

**目标**：U-03 / U-04 / U-05 / U-07 落地，24 个切点全部埋好。

**涉及文件**：
- 🆕 `app/Livewire/Users.php` + `resources/views/livewire/users/index.blade.php`
- 🆕 `app/Livewire/UserForm.php` + `resources/views/livewire/users/form.blade.php`
- 🆕 `app/Livewire/ActivityLogs.php` + `resources/views/livewire/activity-logs/index.blade.php`
- ✏️ `routes/web.php`（users.* / activity-logs.index 三条路由）
- ✏️ `resources/views/layouts/app.blade.php`（导航加「系统管理」组）
- ✏️ 埋点 10 个组件：`Documents.php` `DocumentForm.php` `Customers.php` `CustomerForm.php` `Products.php` `ProductForm.php` `Orders.php` `OrderForm.php` `Ledger.php` `Files.php`
- 🆕 `tests/Feature/UserManagementTest.php`
- 🆕 `tests/Feature/ActivityLogTest.php`

**关键实现点**：
1. **删除类埋点先取快照后删除**（`$label = $doc->doc_no;` 再 `delete()`）。
2. `Users::toggleActive()` 必须**禁止停用自己**（`if ($id === auth()->id()) return addError`），否则管理员能把自己锁死。
3. `UserForm` 非管理员访问 → `abort(403)`；编辑时密码字段留空表示不改。
4. 视图里**列表行的编辑链接** 必须 `route('users.edit', $u->id)`，`$u->id` 恒非 null（来自分页集合），安全；但**任何 `route()` 调用前若参数可能为 null，一律先 `@if` 包住**。
5. 日志页筛选下拉全用原生 `<select class="field-input">` + `@selected()`，**不用 `@js()`、不用 Alpine 搜索拾取器**。
6. 六个新视图**零 `@php`**。

**验收**：新增测试全绿 + 原 103 全绿；手测：建号→用新号登录→操作→日志页能按人/动作/日期筛出来。

---

#### **T04 · 备份服务与定时任务** `P0` `依赖：T01, T02`

**目标**：B-01 / B-02 / B-03 落地，且顺手修掉现有 `Settings::createBackup()` 在 WAL 下的数据风险。

**涉及文件**：
- 🆕 `app/Services/BackupService.php`
- 🆕 `app/Console/Commands/BackupDatabase.php`
- 🆕 `app/Livewire/Backups.php` + `resources/views/livewire/backups/index.blade.php`
- ✏️ `routes/console.php`（`Schedule::command('app:backup')->dailyAt('03:00')->withoutOverlapping()`）
- ✏️ `routes/web.php`（`backups.index`）
- ✏️ `resources/views/layouts/app.blade.php`（导航加「备份管理」）
- ✏️ `app/Livewire/Settings.php`（`createBackup()` 委托 `BackupService::snapshot()`，`copy()` → `VACUUM INTO`）
- 🆕 `tests/Feature/BackupTest.php`

**关键实现点**：
1. **`VACUUM INTO` 不能覆盖已存在文件**，目标路径必须带时间戳且先确保不存在。
2. `BACKUP_GITHUB_TOKEN` 为空 → 直接返回 `['remote' => 'skipped']`，**不抛异常、不写 failed 日志**（本地备份仍算成功）。
3. GitHub API 调用必须 `->timeout(120)->retry(2, 3000)`，且 `404` 在"取 sha"阶段是**正常情况**不是错误。
4. 测试用 `Http::fake()`，**绝不能在测试里真打 GitHub**。
5. `Backups` 页的 `runNow()` 要有 `wire:loading` 反馈；失败时把异常 message 显示出来（小白要能截图给我们看）。

**验收**：`php artisan app:backup` 本地生成 `.sqlite.gz` 且 `gzip -t` 通过；`Http::fake()` 下 PUT 请求体断言正确；备份页显示"最近成功时间"。

---

#### **T05 · 部署改造与 GUI 优先文档** `P0` `依赖：T02, T04`

**目标**：D-01 / D-02 / D-03 / D-04 / D-05 / DOC-01 / DOC-02，交付给非技术用户能自己点完的东西。

**涉及文件**：
- ✏️ `docker/entrypoint.sh`（确保 sqlite 文件 + `app:create-initial-admin` + 建 `storage/backups`）
- ✏️ `docker-compose.yml`（追加 `scheduler` + `cloudflared`，加 `env_file: ./deploy/.env`）
- ✏️ `docker-compose.pull.yml`（同上，GHCR 版）
- 🆕 `deploy/docker-compose.nas.yml`（D-04 可移植模板，全 `${占位变量}`）
- 🆕 `deploy/.env.example`（占位变量 + 每行中文注释）
- ✏️ `NAS-DEPLOY-GUIDE.md`（**重写**：绿联 UGOS 界面点击流，精确到按钮名）
- 🆕 `docs/排障手册.md`（DOC-02）
- ✏️ `使用操作指南.md`（追加 v1.1.0 章节：怎么登录 / 怎么改密 / 怎么建同事账号 / 怎么看日志 / 怎么看备份）
- ✏️ `README.md`

**关键实现点**：
1. `scheduler` 服务与 `app` **共享同两个卷**，`command: php artisan schedule:work`，`restart: unless-stopped`。
2. `app` 服务加 healthcheck：`curl -f http://localhost/up`；`cloudflared` 用 `depends_on: app`。
3. 宿主 `8080:80` 端口映射**保留**（Tunnel 挂了还能内网直连，这是小白的救命后路）。
4. `NAS-DEPLOY-GUIDE.md` 写作要求：
   - 每一步给出**UGOS 里的确切按钮名/菜单路径**（如「Docker → 项目 → 新增 → 选择 docker-compose.yml」）
   - 首次登录账号密码**明文写在文档显眼处**，并配"必须马上改"的警告框
   - Cloudflare 侧从"注册账号"写到"复制 Token"，每步一句话
   - GitHub 备份仓 + PAT 的申请路径写全（Settings → Developer settings → Fine-grained tokens）
5. `docs/排障手册.md` 至少覆盖：打不开页面 / 登录一直跳回 / 忘记密码怎么办（给 `docker exec` 重置命令，但包装成"复制这一行粘进去"）/ 备份显示失败 / Tunnel 离线 / 磁盘满 / 如何看容器日志。
6. 版本发布：`config/version.php` 已在 T01 bump 到 1.1.0，此处确认 `使用操作指南.md` 与之一致（**发版必更**）。

**验收**：在干净环境 `docker compose up -d` → 浏览器 8080 → 看到登录页 → 用文档里的明文密码登录 → 被强制改密 → 进系统；`docker compose logs scheduler` 能看到调度心跳。

---

### 10. 共享知识（跨文件约定）

> 工程师**开工前必读**。这一节是本次所有新代码的统一契约。

#### 10.1 栈痛点规避（**违反即视为 Bug**）

| # | 约定 | 说明 |
|---|---|---|
| S1 | **新视图零 `@php`** | 6 个新 blade 一律不出现 `@php`。需要计算的一律放组件 PHP 侧或模型访问器（如 `$log->action_label`） |
| S2 | **绝不混用行内与块级 `@php`** | 改 `layouts/app.blade.php` 时只删改现有块级 `@php…@endphp`，**禁止新增任何形式的 `@php`** |
| S3 | **表单一律原生控件 + `.field-input` / `.field-label`** | Flux 免费版没有 Input/Select/Textarea。写法：`<label class="field-label">邮箱</label><input type="email" class="field-input" wire:model="email" value="{{ $email }}">` |
| S4 | **SSR 三件套不能漏** | text/email/password → `value="{{ … }}"`；select option → `@selected(…)`；checkbox/radio → `@checked(…)` |
| S5 | **禁止 `@js()`，禁止复杂 `x-data`** | 单引号冲突致命。日志页/用户页的筛选一律用原生 `<select wire:model.live="…">`，不做 Alpine 搜索拾取器 |
| S6 | **`route()` 参数防 null** | 任何 `route('x.edit', $id)` 前，若 `$id` 有 null 可能，必须 `@if($id)` 包住或用 `?:` 兜底。硬 500 的头号杀手 |
| S7 | **筛选属性必配 `updating*` + `resetPage()`** | 沿用 `app/Livewire/Products.php` 现有写法 |
| S8 | **测试必须 `use RefreshDatabase`** | 新测试类照抄现有 Feature 测试头部 |

#### 10.2 命名与调用约定

| 项 | 约定 |
|---|---|
| 日志埋点唯一入口 | `App\Support\ActivityLogger`（静态类，**不注入、不 new**） |
| 埋点调用位置 | 动作方法**成功之后、`return`/`redirect` 之前** |
| 删除类埋点 | **先取 label 快照，再执行删除** |
| `subject_type` 取值 | 小写业务短名：`document` `customer` `order` `product` `user` `file` `ledger` `backup` `system`。**不存 FQCN** |
| action 常量 | 一律引用 `ActivityLog::ACTION_*`，**不写裸字符串** |
| 中文动作名 | 只在 `ActivityLog::actionLabels()` 一处维护 |
| Auth guard | 用默认 `web`，`config/auth.php` **不改** |
| 管理员判定 | `auth()->user()?->is_admin`（注意 `?->`） |
| 新 Livewire 组件布局 | 业务页 `#[Layout('layouts.app')]`；登录/强制改密 `layouts.guest` |
| 新组件命名空间 | 认证类放 `App\Livewire\Auth\*`，其余平铺 `App\Livewire\*`（与现有一致） |
| 服务类 | 有外部 IO 的放 `App\Services\*`；无状态工具放 `App\Support\*` |
| Flash 提示 | 沿用现有两种：列表页 `session()->flash('notify', …)`；表单页 `$this->dispatch('notify', message: …)` |

#### 10.3 部署占位变量命名（`deploy/.env` 统一前缀）

```dotenv
# ── 应用 ──
APP_URL=https://docflow.你的域名.com        # Tunnel 域名，必须 https
APP_TIMEZONE=Asia/Shanghai

# ── 初始管理员（首次启动自动创建；登录后强制改密）──
ADMIN_NAME=管理员
ADMIN_EMAIL=admin@docflow.local
ADMIN_PASSWORD=请自行设置初始密码

# ── SQLite（WAL）──
DB_JOURNAL_MODE=WAL
DB_BUSY_TIMEOUT=5000
DB_SYNCHRONOUS=NORMAL

# ── 反向代理（仅 Cloudflare Tunnel(https) 场景需要；局域网 http 直连请留空，否则会被误判 https 导致 419）──
TRUSTED_PROXIES=

# ── Cloudflare Tunnel ──
CF_TUNNEL_TOKEN=在此粘贴Cloudflare控制台复制的Token

# ── GitHub 备份保险箱 ──
BACKUP_GITHUB_TOKEN=github_pat_xxxxxxxx     # 留空 = 只做本地备份，不推云端
BACKUP_GITHUB_OWNER=qaz12332
BACKUP_GITHUB_REPO=docflow-backup
BACKUP_GITHUB_BRANCH=main
BACKUP_PATH_PREFIX=docflow
BACKUP_KEEP_LOCAL=20
BACKUP_KEEP_REMOTE=30
BACKUP_DAILY_AT=03:00
```

命名规则：应用级用 Laravel 原生名；部署新增一律 `ADMIN_*` / `BACKUP_*` / `CF_*` 三个前缀，**不发明第四个前缀**。

#### 10.4 数据与安全约定

- 所有时间存 UTC，展示走 `APP_TIMEZONE=Asia/Shanghai`。
- 密码哈希由 `User::casts()` 的 `'password' => 'hashed'` **自动完成**，业务代码**禁止手动 `Hash::make()`**（会双重哈希）。唯一例外是 `Hash::check()` 校验旧密码。
- 操作日志**只增不改不删**（`ActivityLog` 不提供任何 update/delete 入口，页面上也不放删除按钮）。
- 备份文件命名统一 `backup_YmdHis.sqlite.gz`，本地存 `storage/backups/`，远端存 `backups/{BACKUP_PATH_PREFIX}/`。
- 备份/日志写入失败**一律不阻塞主业务**（`try/catch + report()`）。
- SQLite 快照**只允许 `VACUUM INTO`**，全项目禁止再对 `database.sqlite` 用 `copy()`（含旧代码，T04 一并改掉）。

---

### 11. 任务依赖图

```mermaid
graph TD
    T01["T01 · 数据底座与基础设施<br/>迁移×2 / ActivityLog / ActivityLogger<br/>config(WAL,backup,version) / TestCase actingAs<br/><b>P0 · 保住 103 测试基线</b>"]
    T02["T02 · 认证与访问控制<br/>EnsureAccountUsable / AuthController<br/>Login / PasswordChange / layouts.guest<br/>routes auth 组 / CreateInitialAdmin<br/><b>P0 · U-01 U-02</b>"]
    T03["T03 · 用户管理 + 操作日志<br/>Users / UserForm / ActivityLogs<br/>10 个组件共 24 处埋点<br/><b>P0 · U-03 U-04 U-05 U-07</b>"]
    T04["T04 · 备份服务与定时任务<br/>BackupService / app:backup / Backups 页<br/>Scheduler + 修掉 copy() 风险<br/><b>P0 · B-01 B-02 B-03</b>"]
    T05["T05 · 部署改造与 GUI 文档<br/>entrypoint / compose×3 / cloudflared<br/>NAS 手册 / 排障手册 / 操作指南<br/><b>P0 · D-01~D-05 DOC-01 DOC-02</b>"]

    T01 --> T02
    T01 --> T03
    T01 --> T04
    T02 --> T03
    T02 --> T04
    T02 --> T05
    T04 --> T05

    T03 -.->|可并行| T04

    style T01 fill:#dbe7fe,stroke:#2451eb,stroke-width:2px
    style T02 fill:#dbe7fe,stroke:#2451eb,stroke-width:2px
    style T03 fill:#eff5ff,stroke:#3b6bf6
    style T04 fill:#eff5ff,stroke:#3b6bf6
    style T05 fill:#fef3c7,stroke:#d97706,stroke-width:2px
```

**关键路径**：`T01 → T02 → T04 → T05`
**可并行**：T03 与 T04 在 T02 完成后可同时开工（二者仅在 `layouts/app.blade.php` 导航区有一处轻微交集，约定 T03 先加「系统管理」分组，T04 只往该分组追加一行）。

---

### 12. 需求覆盖自检表

| 需求 | 覆盖任务 | 说明 |
|---|---|---|
| U-01 登录登出 | T02 | Login 组件 + AuthController::logout |
| U-02 首启建管理员 + 强制改密 | T02 | CreateInitialAdmin + EnsureAccountUsable + PasswordChange |
| U-03 管理员创建用户 | T03 | UserForm（不做邮件邀请，见 Q4） |
| U-04 操作日志记录 | T01(表/helper) + T03(24 切点) | 维度：操作者/时间/动作/对象/IP/描述 |
| U-05 日志查看页 | T03 | 筛选（人/动作/日期/关键词）+ 分页 30 |
| U-06 自助改密 | T02 | PasswordChange 非 forced 分支 |
| U-07 用户列表停用/启用 | T03 | Users::toggleActive，禁止停用自己 |
| U-08 密码强度提示 | T02 | 服务端 `Rules\Password` + 文案提示（不引 Alpine） |
| D-01 常驻服务 | T05 | compose: app + scheduler + cloudflared |
| D-02 首启初始化 | T02(命令) + T05(entrypoint) | 全自动，零命令 |
| D-03 Cloudflare Tunnel | T05 | Token 模式 + trustProxies + 配置片段 |
| D-04 可移植 compose 模板 | T05 | `deploy/docker-compose.nas.yml` + `.env.example` |
| D-05 域名绑定指引 | T05 | 文档章节（仅说明） |
| B-01 自动备份到 GitHub | T04 | VACUUM INTO + gzip + Contents API + 日志可查 |
| B-02 备份管理页 | T04 | 最近成功/失败时间 + 立即备份 + 下载 |
| B-03 多仓库/保留策略 | T04 | 本地 20 / 远端 30，配置化（多仓库暂不做，配置结构预留） |
| DOC-01 GUI 部署文档 | T05 | NAS-DEPLOY-GUIDE.md 重写 |
| DOC-02 排障文档 | T05 | docs/排障手册.md |

**P0 全覆盖 ✅　P1 全覆盖 ✅　P2：U-08 ✅ / D-05 ✅ / B-03 部分（保留策略✅，多仓库预留配置结构，暂不实现）**
