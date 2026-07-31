<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseRecord extends Model
{
    protected $fillable = [
        'record_date', 'supplier', 'product_name', 'qty', 'unit', 'unit_price', 'total', 'remark',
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
}
