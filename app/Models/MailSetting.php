<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * v5.6.0：发件邮箱（SMTP）设置，单行 id=1。
 *
 * password 使用 Laravel encrypted cast 加密入库（依赖 APP_KEY）；
 * 读取时自动解密，绝不写入日志/备份快照明文。
 */
class MailSetting extends Model
{
    protected $fillable = [
        'host', 'port', 'encryption', 'username', 'password', 'from_address', 'from_name', 'templates',
    ];

    protected $casts = [
        'password' => 'encrypted',
        'port' => 'integer',
        'templates' => 'array',
    ];

    /** 当前唯一的邮件设置（id=1）。 */
    public static function current(): ?self
    {
        return static::find(1);
    }
}
