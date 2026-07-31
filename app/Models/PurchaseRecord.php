<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseRecord extends Model
{
    protected $fillable = [
        'record_date', 'supplier', 'product_name', 'qty', 'unit', 'unit_price', 'total', 'remark',
    ];

    protected $casts = [
        'record_date' => 'date',
        'qty' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
    ];
}
