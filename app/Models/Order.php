<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_no', 'customer_id', 'source_document_id', 'type', 'status',
        'order_date', 'delivery_date', 'reconcile_date', 'settle_date',
        'total_amount', 'currency', 'remark',
    ];

    protected $casts = [
        'order_date' => 'date',
        'delivery_date' => 'date',
        'reconcile_date' => 'date',
        'settle_date' => 'date',
        'total_amount' => 'decimal:2',
    ];

    public const TYPE_SALE = 'sale';
    public const TYPE_PURCHASE = 'purchase';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_RECONCILED = 'reconciled';
    public const STATUS_SETTLED = 'settled';

    public static function statusLabel(string $status): string
    {
        return [
            self::STATUS_DRAFT => '草稿',
            self::STATUS_SHIPPED => '已发货',
            self::STATUS_RECONCILED => '已对账',
            self::STATUS_SETTLED => '已结款',
        ][$status] ?? $status;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * 来源文档：本订单是由哪张报价单 / 送货单生成的（订单关联文档，先有报价才有订单）。
     */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function salesRecords(): HasMany
    {
        return $this->hasMany(SalesRecord::class);
    }

    public function purchaseRecords(): HasMany
    {
        return $this->hasMany(PurchaseRecord::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
