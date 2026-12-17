<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Docker 部署

本项目提供多阶段 Docker 镜像，方便在其他机器一键部署（SQLite 单机版，无需额外数据库）。镜像内置 `npm run build` 产物与 PHP 生产依赖，启动即用。

> 🆕 **v5.0.0 白牌化**：系统不预置任何具体公司的名称、LOGO 或证照信息。首次登录后按弹窗引导到「系统设置」填写公司名称并上传 LOGO，商务文件表头与邮件签名会自动使用客户自己的信息。已填公司名的现场部署不受影响。

> 🆕 **v1.1.0 多用户 + 常驻部署**：首次启动自动建初始管理员（邮箱 `admin@docflow.local`，初始密码由 `ADMIN_PASSWORD` 自行设置，登录后强制改密），支持外网访问（Cloudflare Tunnel）与每日自动备份（GitHub 私有仓库）。
>
> **NAS（绿联/群晖/威联通）GUI 点击式部署 → 看 [`NAS-DEPLOY-GUIDE.md`](NAS-DEPLOY-GUIDE.md)**
> **常见故障排查 → 看 [`docs/排障手册.md`](docs/排障手册.md)**

### 快速开始（本机）

```bash
# 1) 准备部署配置（含初始管理员、可选 Tunnel/GitHub 备份）
cp deploy/.env.example deploy/.env

# 2) 启动（app + scheduler 定时备份 + cloudflared 隧道）
docker compose up -d --build

# 3) 浏览器访问 http://localhost:8080，用默认管理员登录后强制改密
```

首次启动会自动执行：建 SQLite 文件 → 数据库迁移 → 幂等建初始管理员 → `storage` 软链 → 预生成邮件 PDF 中文字体缓存（仅首次较慢）。

### 数据持久化

`docker-compose.yml` 已用命名卷保存 `database/`（SQLite）与 `storage/`（上传文件、字体缓存、日志、备份），容器重建不丢数据。

### 自定义配置（域名 / 隧道 / 备份）

所有可配置项集中在 `deploy/.env`（参考 `deploy/.env.example`），按前缀分组：

- `ADMIN_*`：初始管理员账号
- `BACKUP_*`：GitHub 备份（Token 留空 = 只做本地备份）
- `CF_TUNNEL_TOKEN`：Cloudflare Tunnel Token（外网访问）
- `APP_URL` / `TRUSTED_PROXIES`：Tunnel 场景必须 `https://域名` + `*`

### 手动构建 / 运行（可选进阶）

```bash
docker build -t docflow-app .
docker run -d -p 8080:80 \
  -v docflow-storage:/var/www/html/storage \
  docflow-app
```
