<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * 操作日志埋点唯一入口（全项目静态调用，不注入、不 new）。
 *
 * 硬约束：日志写失败一律 try/catch + report()，绝不阻塞主业务、绝不让业务动作 500。
 * CLI / 定时任务场景下 Auth::user() 为 null，必须容忍（user_name 记 '系统'）。
 */
class ActivityLogger
{
    /**
     * 通用埋点。
     *
     * @param  string       $action       ActivityLog::ACTION_* 常量
     * @param  string|null  $subjectType  业务短名：document/customer/order/product/user/file/ledger/backup/system
     * @param  int|null     $subjectId    对象主键（不加外键，对象删除后日志保留痕迹）
     * @param  string|null  $subjectLabel 对象快照（doc_no / 客户名 / 订单号等）
     * @param  string|null  $description  人话描述
     */
    public static function log(
        string $action,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $subjectLabel = null,
        ?string $description = null,
    ): void {
        try {
            ActivityLog::create(array_merge(static::context(), [
                'action' => $action,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'subject_label' => $subjectLabel,
                'description' => $description,
                'created_at' => now(),
            ]));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * 便捷埋点：创建。
     */
    public static function created(Model $model, string $type, string $label): void
    {
        static::log(ActivityLog::ACTION_CREATE, $type, $model->getKey(), $label);
    }

    /**
     * 便捷埋点：修改。
     */
    public static function updated(Model $model, string $type, string $label): void
    {
        static::log(ActivityLog::ACTION_UPDATE, $type, $model->getKey(), $label);
    }

    /**
     * 便捷埋点：删除。
     * ⚠️ 调用方必须先取 label 快照、后执行删除，再调用本方法。
     */
    public static function deleted(string $type, int $id, string $label): void
    {
        static::log(ActivityLog::ACTION_DELETE, $type, $id, $label);
    }

    /**
     * 便捷埋点：导出。
     */
    public static function exported(string $type, string $description): void
    {
        static::log(ActivityLog::ACTION_EXPORT, $type, null, null, $description);
    }

    /**
     * 组装操作者上下文：user_id / user_name 快照 / ip_address。
     *
     * @return array<string, mixed>
     */
    private static function context(): array
    {
        $user = Auth::user();

        $ip = null;
        try {
            $ip = request()->ip();
        } catch (\Throwable) {
            $ip = null; // CLI / 无请求上下文时静默降级
        }

        return [
            'user_id' => $user?->id,
            'user_name' => $user?->name ?? '系统',
            'ip_address' => $ip,
        ];
    }
}
