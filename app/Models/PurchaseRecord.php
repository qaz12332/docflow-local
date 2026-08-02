<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRecord extends Model
{
    // 支出分类：原材料采购联动库存；其余仅为花费、不动库存
    public const CATEGORY_RAW_MATERIAL = 'raw_material';
    public const CATEGORY_RENT = 'rent';
    public const CATEGORY_UTILITIES = 'utilities';
    public const CATEGORY_SUPPLIES = 'supplies';
    public const CATEGORY_OTHER = 'other';

    public static array $categoryLabels = [
        self::CATEGORY_RAW_MATERIAL => '原材料采购',
        self::CATEGORY_RENT => '房租',
        self::CATEGORY_UTILITIES => '水电',
        self::CATEGORY_SUPPLIES => '日常用品',
        self::CATEGORY_OTHER => '其他',
    ];

    protected $fillable = [
        'record_date', 'category', 'supplier', 'product_name', 'qty', 'unit', 'unit_price', 'total', 'remark',
        'order_id', 'order_item_id',
    ];

    protected $casts = [
        'record_date' => 'date',
        'qty' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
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
}
