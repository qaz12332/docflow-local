<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 操作日志（只读模型）。
 *
 * 日志只增不改不删：本模型不提供任何 update / delete 入口，页面也不放删除按钮。
 * 表结构只有 created_at（无 updated_at），模型关闭自动时间戳并手工写入 created_at。
 */
class ActivityLog extends Model
{
    /** 动作字典（唯一真源，action 值一律引用这些常量，不写裸字符串）。 */
    public const ACTION_LOGIN = 'login';
    public const ACTION_LOGOUT = 'logout';
    public const ACTION_LOGIN_FAILED = 'login_failed';
    public const ACTION_CREATE = 'create';
    public const ACTION_UPDATE = 'update';
    public const ACTION_DELETE = 'delete';
    public const ACTION_EXPORT = 'export';
    public const ACTION_PASSWORD_CHANGED = 'password_changed';
    public const ACTION_USER_CREATED = 'user_created';
    public const ACTION_USER_UPDATED = 'user_updated';
    public const ACTION_USER_DISABLED = 'user_disabled';
    public const ACTION_USER_ENABLED = 'user_enabled';
    public const ACTION_BACKUP_SUCCEEDED = 'backup_succeeded';
    public const ACTION_BACKUP_FAILED = 'backup_failed';
    public const ACTION_RESTORE_SUCCEEDED = 'restore_succeeded';
    public const ACTION_RESTORE_FAILED = 'restore_failed';

    /** 日志不可变：不自动维护 created_at / updated_at。 */
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'user_name',
        'action',
        'subject_type',
        'subject_id',
        'subject_label',
        'description',
        'ip_address',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'subject_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 动作中文名（视图只调该访问器，不在 blade 里写 match/if 链）。
     */
    public function getActionLabelAttribute(): string
    {
        return static::actionLabels()[$this->action] ?? $this->action;
    }

    /**
     * 动作中文映射（唯一维护点）。
     *
     * @return array<string, string>
     */
    public static function actionLabels(): array
    {
        return [
            self::ACTION_LOGIN => '登录',
            self::ACTION_LOGOUT => '登出',
            self::ACTION_LOGIN_FAILED => '登录失败',
            self::ACTION_CREATE => '创建',
            self::ACTION_UPDATE => '修改',
            self::ACTION_DELETE => '删除',
            self::ACTION_EXPORT => '导出',
            self::ACTION_PASSWORD_CHANGED => '修改密码',
            self::ACTION_USER_CREATED => '新建账号',
            self::ACTION_USER_UPDATED => '修改账号',
            self::ACTION_USER_DISABLED => '停用账号',
            self::ACTION_USER_ENABLED => '启用账号',
            self::ACTION_BACKUP_SUCCEEDED => '备份成功',
            self::ACTION_BACKUP_FAILED => '备份失败',
            self::ACTION_RESTORE_SUCCEEDED => '还原成功',
            self::ACTION_RESTORE_FAILED => '还原失败',
        ];
    }

    /**
     * 日志筛选（U-05 日志页复用）。
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(! empty($filters['user_id']), fn (Builder $q) => $q->where('user_id', $filters['user_id']))
            ->when(! empty($filters['action']), fn (Builder $q) => $q->where('action', $filters['action']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when(! empty($filters['search']), fn (Builder $q) => $q->where(function (Builder $sub) use ($filters) {
                $sub->where('subject_label', 'like', '%'.$filters['search'].'%')
                    ->orWhere('description', 'like', '%'.$filters['search'].'%');
            }));
    }
}
