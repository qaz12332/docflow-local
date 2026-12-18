<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // v5.6.0：把「系统设置 → 邮件设置」里保存的 SMTP 配置注入运行期 mail 配置（未配置则沿用 .env）
        \App\Support\MailConfig::apply();
    }
}
