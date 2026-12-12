<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * 快捷支出项目（v1.5.0 新增）：记账页按钮条的共享清单，所有账号共用。
 *
 * item_key 为稳定业务键：种子值与 config/ledger_quick_items.php 的键一致，
 * 用户在管理弹层新增时回填 item_<id>，编辑时不可改（保证 selectQuickItem 入参稳定）。
 * 无 SoftDeletes：删除即物理删本表行，历史 purchase_records 不受影响。
 */
class QuickExpenseItem extends Model
{
    /** @var array<int, string> 允许批量赋值的字段 */
    protected $fillable = [
        'item_key', 'name', 'category', 'inventory', 'is_active', 'sort_order',
    ];

    /** @var array<string, string> 类型转换：布尔开关与排序号 */
    protected $casts = [
        'inventory' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * 启用项按 sort_order、id 升序，与 quickItems() 的渲染契约（架构 §10.2）一致。
     *
     * @param  Builder<QuickExpenseItem>  $query
     * @return Builder<QuickExpenseItem>
     */
    public function scopeActiveOrdered(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
