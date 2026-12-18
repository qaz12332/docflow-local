<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    protected $fillable = [
        'product_name', 'qty', 'unit', 'last_updated', 'remark', 'sort_order',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'last_updated' => 'datetime',
        'sort_order' => 'integer',
    ];
}
