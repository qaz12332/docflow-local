<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * T01 数据底座与基础设施：迁移结构、ActivityLog 模型、ActivityLogger 埋点。
 */
class DataInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_users表包含四个新增认证列(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'is_admin'));
        $this->assertTrue(Schema::hasColumn('users', 'is_active'));
        $this->assertTrue(Schema::hasColumn('users', 'must_change_password'));
        $this->assertTrue(Schema::hasColumn('users', 'last_login_at'));
    }

    public function test_users新列默认值正确且must_change_password为false(): void
    {
        $user = User::factory()->create();

        $fresh = $user->fresh();
        $this->assertFalse($fresh->is_admin);
        $this->assertTrue($fresh->is_active);
        // 硬约束：默认必须是 false，否则测试用户全被弹到改密页
        $this->assertFalse($fresh->must_change_password);
        $this->assertNull($fresh->last_login_at);
    }

    public function test_users表存在is_active索引(): void
    {
        $names = collect(Schema::getIndexes('users'))->pluck('name');

        $this->assertTrue($names->contains('users_is_active_index'), '缺少 users_is_active_index');
    }

    public function test_activity_logs表结构完整且无updated_at(): void
    {
        $this->assertTrue(Schema::hasTable('activity_logs'));

        foreach ([
            'id', 'user_id', 'user_name', 'action', 'subject_type', 'subject_id',
            'subject_label', 'description', 'ip_address', 'created_at',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('activity_logs', $column), "activity_logs 缺列：{$column}");
        }

        // 日志不可变：只有 created_at，没有 updated_at
        $this->assertFalse(Schema::hasColumn('activity_logs', 'updated_at'), '日志表不应有 updated_at');
    }

    public function test_activity_logs表包含三个复合索引(): void
    {
        $names = collect(Schema::getIndexes('activity_logs'))->pluck('name');

        $this->assertTrue($names->contains('activity_logs_created_at_index'));
        $this->assertTrue($names->contains('activity_logs_user_id_created_at_index'));
        $this->assertTrue($names->contains('activity_logs_action_created_at_index'));
        $this->assertTrue($names->contains('activity_logs_subject_type_subject_id_index'));
    }

    public function test_activity_logger写入完整日志含双快照字段(): void
    {
        $user = auth()->user();

        ActivityLogger::log(
            ActivityLog::ACTION_LOGIN,
            'user',
            $user->id,
            $user->name,
            '测试登录日志'
        );

        $log = ActivityLog::query()->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($user->name, $log->user_name);      // user_name 快照
        $this->assertSame(ActivityLog::ACTION_LOGIN, $log->action);
        $this->assertSame('user', $log->subject_type);
        $this->assertSame($user->id, $log->subject_id);
        $this->assertSame($user->name, $log->subject_label);  // subject_label 快照
        $this->assertSame('测试登录日志', $log->description);
        $this->assertNotNull($log->created_at);
    }

    public function test_activity_logger便捷方法created_updated_deleted_exported(): void
    {
        $user = User::factory()->create();

        ActivityLogger::created($user, 'user', $user->name);
        ActivityLogger::updated($user, 'user', $user->name);
        ActivityLogger::deleted('user', $user->id, $user->name);
        ActivityLogger::exported('user', '导出测试 CSV（1 条）');

        $actions = ActivityLog::query()->pluck('action')->all();

        $this->assertContains(ActivityLog::ACTION_CREATE, $actions);
        $this->assertContains(ActivityLog::ACTION_UPDATE, $actions);
        $this->assertContains(ActivityLog::ACTION_DELETE, $actions);
        $this->assertContains(ActivityLog::ACTION_EXPORT, $actions);
    }

    public function test_activity_logger无登录用户时写系统日志不崩溃(): void
    {
        Auth::logout();

        ActivityLogger::log(ActivityLog::ACTION_LOGIN_FAILED, 'user', null, 'nobody@example.com');

        $log = ActivityLog::query()->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertNull($log->user_id);
        $this->assertSame('系统', $log->user_name);
    }

    public function test_动作字典中文映射(): void
    {
        $this->assertSame('登录', ActivityLog::actionLabels()[ActivityLog::ACTION_LOGIN]);
        $this->assertSame('登出', ActivityLog::actionLabels()[ActivityLog::ACTION_LOGOUT]);
        $this->assertSame('删除', ActivityLog::actionLabels()[ActivityLog::ACTION_DELETE]);
        $this->assertSame('备份成功', ActivityLog::actionLabels()[ActivityLog::ACTION_BACKUP_SUCCEEDED]);

        $log = new ActivityLog(['action' => ActivityLog::ACTION_DELETE]);
        $this->assertSame('删除', $log->action_label);
    }

    public function test_activity_logger_scopeFilter按关键词和动作筛选(): void
    {
        ActivityLogger::log(ActivityLog::ACTION_CREATE, 'document', 1, 'HT-2026-001', '创建单据');
        ActivityLogger::log(ActivityLog::ACTION_DELETE, 'customer', 2, '某客户', '删除客户');

        $bySearch = ActivityLog::query()->filter(['search' => 'HT-2026-001'])->get();
        $this->assertCount(1, $bySearch);
        $this->assertSame(ActivityLog::ACTION_CREATE, $bySearch->first()->action);

        $byAction = ActivityLog::query()->filter(['action' => ActivityLog::ACTION_DELETE])->get();
        $this->assertCount(1, $byAction);
        $this->assertSame('customer', $byAction->first()->subject_type);

        $byUser = ActivityLog::query()->filter(['user_id' => auth()->id()])->get();
        $this->assertCount(2, $byUser);
    }
}
