# syntax=docker/dockerfile:1

# ───────────────────────────────────────────────
# 阶段 1：安装 PHP 依赖（仅生产依赖）
# ───────────────────────────────────────────────
FROM composer:2 AS composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --optimize-autoloader --no-scripts --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-scripts --no-interaction

# ───────────────────────────────────────────────
# 阶段 2：构建前端资源（Vite / Tailwind / FluxUI）
# ───────────────────────────────────────────────
FROM node:22-bookworm AS node_builder
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# 前端 CSS 引用了 composer 依赖：resources/css/app.css 的 @import/@source 指向 vendor/，
# 但 .dockerignore 排除了 /vendor，node 阶段需从 composer 阶段补齐以下路径。
# 注意：@import flux.css 是硬依赖（缺失直接 build 失败），@source 缺失仅警告。
COPY --from=composer /app/vendor/livewire/flux ./vendor/livewire/flux
COPY --from=composer /app/vendor/laravel/framework/src/Illuminate/Pagination ./vendor/laravel/framework/src/Illuminate/Pagination
RUN node -v && node -p "process.platform + '/' + process.arch" && ls node_modules/lightningcss-*/ 2>/dev/null | head -5 && npm run build

# ───────────────────────────────────────────────
# 阶段 3：运行镜像（Apache + PHP 8.4）
# ───────────────────────────────────────────────
# 用 8.4-apache-bookworm（tag 规则=版本-服务器-发行版）而非默认的 8.4-apache：
# composer.lock 的 symfony 8.1 系要求 PHP >= 8.4.1
# （8.3 运行会 platform_check Fatal）；显式锁 bookworm 与 8.3 时代同一 Debian，
# apt 包名与扩展内置清单完全一致，避免 trixie（8.4 默认 tag）的包名差异。
FROM php:8.4-apache-bookworm AS app

# 系统依赖（gd / intl / zip 等扩展所需；curl 供 compose healthcheck 探活 /up）
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev libjpeg-dev libfreetype6-dev libicu-dev libzip-dev git unzip curl \
    && rm -rf /var/lib/apt/lists/*

# PHP 扩展
# php:8.4-apache-bookworm 官方镜像已内置（静态编译）：pdo_sqlite、sqlite3、curl、mbstring、opcache、
# tokenizer、xml、dom、simplexml、fileinfo 等（configure 含 --with-pdo-sqlite=/usr
# --with-sqlite3=/usr --with-curl --enable-mbstring，且 docker-php-ext-enable opcache）。
# 这里只安装镜像【未内置】的 gd/intl/zip/bcmath。
# 注意：不要对已内置扩展再 docker-php-ext-install——脚本不检查已加载、会盲目重编，
# 而镜像构建后已 purge dev 头文件（如 libsqlite3-dev），重编必报 configure 错（sqlite3 已实证）。
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        gd intl zip bcmath

# Apache：开启 rewrite，docroot 指向 public，允许 .htaccess
RUN a2enmod rewrite \
    && sed -i 's#DocumentRoot /var/www/html#DocumentRoot /var/www/html/public#' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && echo 'DirectoryIndex index.php' > /etc/apache2/conf-available/zz-directoryindex.conf \
    && a2enconf zz-directoryindex

WORKDIR /var/www/html

# 应用代码 + 依赖 + 前端资源
COPY . .
COPY --from=composer /app/vendor ./vendor
COPY --from=node_builder /app/public/build ./public/build

# .dockerignore 排除了 /storage，构建期 package:discover / livewire:publish 需要目录存在
# （config/view.php 用 realpath() 取编译视图路径，目录缺失会抛 "Please provide a valid cache path"）
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/testing storage/framework/views \
        storage/app/private storage/app/public storage/logs storage/backups bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# 生产 PHP 配置（字体解析需要较大内存，install 命令内部会再临时提到 1024M）
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'memory_limit=512M\nupload_max_filesize=20M\npost_max_size=24M\n' >> "$PHP_INI_DIR/php.ini"

# 生产 .env（注意：**不**在镜像里生成 APP_KEY —— 镜像公开推送到 GHCR，固化密钥=公开密钥。
# 运行期由 docker/entrypoint.sh 决定：deploy/.env 填了 APP_KEY 就用它；留空则容器首启自动生成并导出。）
#
# 【禁止 route:cache】Livewire 的脚本/更新路由前缀由 EndpointResolver::prefix() 算出：
#   '/livewire-' . substr(hash('sha256', config('app.key').'livewire-endpoint'), 0, 8)
# 构建期 APP_KEY 为空，route:cache 会把「空密钥前缀」冻进路由缓存；运行期 entrypoint
# 生成真实 APP_KEY，@livewireScripts 渲染出的是「真实密钥前缀」，二者对不上 →
# livewire.min.js 与 /livewire-{hash}/update 全部 404，登录组件无法提交。
# 因此这里只跑 package:discover，不做 route:cache（本项目同样未使用 config:cache）。
#
# 【双保险】livewire:publish --assets 把 JS/CSS 发布到 public/vendor/livewire/，
# FrontendAssets::usePublishedAssetsIfAvailable() 检测到 manifest.json 后会改用
# 静态路径 /vendor/livewire/livewire.min.js?id={version}，彻底与 APP_KEY 解耦。
RUN cp .env.example .env \
    && sed -i 's#^APP_ENV=.*#APP_ENV=production#' .env \
    && sed -i 's#^APP_DEBUG=.*#APP_DEBUG=false#' .env \
    && sed -i 's#^APP_URL=.*#APP_URL=http://localhost:8080#' .env \
    && php artisan package:discover --ansi \
    && php artisan livewire:publish --assets

# 启动脚本：迁移 / 软链 / 字体缓存 / 权限
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
