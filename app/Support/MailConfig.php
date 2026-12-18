<?php

namespace App\Support;

use App\Models\MailSetting;
use Illuminate\Support\Facades\Mail;

/**
 * v5.6.0：把「系统设置 → 邮件设置」里保存的 SMTP 参数注入 Laravel 运行期 mail 配置。
 *
 * - 未配置（无记录或 host 为空）时完全不动默认配置，沿用 .env 的 MAIL_*；
 * - 配置后 mail.default 切到 smtp，发件人 / 服务器 / 账号 / 授权码都来自数据库，
 *   密码用 encrypted cast 加密存储；随时可在系统设置里替换。
 */
class MailConfig
{
    /** 读取数据库里的邮件设置并应用；未配置或表不存在时返回 false。 */
    public static function apply(): bool
    {
        try {
            $setting = MailSetting::current();
        } catch (\Throwable $e) {
            return false;
        }

        if (! $setting || trim((string) $setting->host) === '') {
            return false;
        }

        self::applyValues([
            'host' => (string) $setting->host,
            'port' => (int) ($setting->port ?: 465),
            'encryption' => (string) ($setting->encryption ?: 'ssl'),
            'username' => (string) ($setting->username ?? ''),
            'password' => (string) ($setting->password ?? ''),
            'from_address' => (string) ($setting->from_address ?? ''),
            'from_name' => (string) ($setting->from_name ?? ''),
        ]);

        return true;
    }

    /**
     * 把一组 SMTP 参数写入当前请求运行期 config（测试发送时可直接使用表单里的未保存值）。
     *
     * @param  array{host?:string, port?:int|string, encryption?:string, username?:string, password?:string, from_address?:string, from_name?:string}  $values
     */
    public static function applyValues(array $values): void
    {
        $encryption = strtolower((string) ($values['encryption'] ?? 'ssl'));
        // ssl = 隐式 TLS（465 → scheme smtps）；tls / none = 普通 smtp（服务器支持时自动 STARTTLS）
        $scheme = $encryption === 'ssl' ? 'smtps' : 'smtp';

        $host = trim((string) ($values['host'] ?? ''));
        $port = (int) ($values['port'] ?? 0);
        if ($port <= 0) {
            $port = $encryption === 'ssl' ? 465 : 587;
        }

        $username = trim((string) ($values['username'] ?? ''));
        $password = (string) ($values['password'] ?? '');
        $fromAddress = trim((string) ($values['from_address'] ?? ''))
            ?: ($username !== '' ? $username : (string) config('mail.from.address'));
        $fromName = trim((string) ($values['from_name'] ?? '')) ?: (string) config('mail.from.name');

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.scheme' => $scheme,
            'mail.mailers.smtp.username' => $username !== '' ? $username : null,
            'mail.mailers.smtp.password' => $password !== '' ? $password : null,
            'mail.mailers.smtp.timeout' => 20,
            'mail.from.address' => $fromAddress,
            'mail.from.name' => $fromName,
        ]);

        // 清掉已解析的 mailer 实例，确保新配置立即生效
        try {
            Mail::purge();
        } catch (\Throwable $e) {
            // 忽略
        }
    }
}
