<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRecord extends Model
{
    // 支出分类：v5.8.0 起所有类别均可勾选入库（affects_inventory）联动库存；
    // 原材料化学品（raw_material）恒视为入库，其余类别按勾选值生效。
    public const CATEGORY_RAW_MATERIAL = 'raw_material';
    public const CATEGORY_RENT = 'rent';
    public const CATEGORY_UTILITIES = 'utilities'; // 旧值，仅展示兼容
    public const CATEGORY_SUPPLIES = 'supplies';   // 旧值，仅展示兼容
    public const CATEGORY_OTHER = 'other';

    // v1.7.0 新增 5 个类别常量：均不入库，仅作支出分类
    public const CATEGORY_PACKAGE = 'package';             // 原材料包装品
    public const CATEGORY_EQUIPMENT = 'equipment';         // 设备
    public const CATEGORY_TRANSPORT = 'transport';         // 交通
    public const CATEGORY_ENTERTAINMENT = 'entertainment'; // 餐饮娱乐
    public const CATEGORY_DAILY = 'daily';                 // 日常（承接旧「日常用品」的新分类）

    /**
     * 展示映射：8 个新建类 + 2 个旧兼容类 = 10 键。
     * 用途：categoryLabel() 展示、导出 CSV、支出卡分类名。
     * 注意：raw_material 仅改显示名，code 值不变；旧类 utilities/supplies 只在这里出现。
     */
    public static array $categoryLabels = [
        self::CATEGORY_RAW_MATERIAL => '原材料化学品',
        self::CATEGORY_PACKAGE => '原材料包装品',
        self::CATEGORY_EQUIPMENT => '设备',
        self::CATEGORY_RENT => '房租',
        self::CATEGORY_TRANSPORT => '交通',
        self::CATEGORY_ENTERTAINMENT => '餐饮娱乐',
        self::CATEGORY_DAILY => '日常',
        self::CATEGORY_OTHER => '其他',
        // ↓ 仅历史兼容：历史记录仍显示原名，绝不刷库
        self::CATEGORY_UTILITIES => '水电',
        self::CATEGORY_SUPPLIES => '日常用品',
    ];

    /**
     * 新建可选白名单：8 键，与 $categoryLabels 前 8 项一致。
     * 用途：新建项目抽屉下拉、saveQuickItem() 的 qiCategory 校验、config 契约说明。
     * 硬契约：utilities/supplies 绝不出现在这里 → 旧 code 不从下拉漏出。
     */
    public static array $creatableCategories = [
        self::CATEGORY_RAW_MATERIAL => '原材料化学品',
        self::CATEGORY_PACKAGE => '原材料包装品',
        self::CATEGORY_EQUIPMENT => '设备',
        self::CATEGORY_RENT => '房租',
        self::CATEGORY_TRANSPORT => '交通',
        self::CATEGORY_ENTERTAINMENT => '餐饮娱乐',
        self::CATEGORY_DAILY => '日常',
        self::CATEGORY_OTHER => '其他',
    ];

    protected $fillable = [
        'record_date', 'category', 'supplier', 'product_name', 'qty', 'unit', 'unit_price', 'total', 'remark',
        'order_id', 'order_item_id', 'affects_inventory',
    ];

    protected $casts = [
        'record_date' => 'date',
        'qty' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
        'affects_inventory' => 'boolean',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function categoryLabel(): string
    {
        return self::$categoryLabels[$this->category] ?? $this->category;
    }

    public function scopeRawMaterial(Builder $query): Builder
    {
        return $query->where('category', self::CATEGORY_RAW_MATERIAL);
    }

    /**
     * v5.8.0：所有「会联动库存」的入库记录（进/出/存统计口径）。
     *
     * - 原材料化学品（category=raw_material）恒视为入库，兼容历史数据与直接建行的测试；
     * - 其余类别按 affects_inventory 标记（常用项目勾选入库后记支出时写 true）。
     */
    public function scopeInventoryAffecting(Builder $query): Builder
    {
        return $query->where('category', self::CATEGORY_RAW_MATERIAL)
            ->orWhere('affects_inventory', true);
    }
}
