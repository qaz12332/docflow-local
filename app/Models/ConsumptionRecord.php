<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsumptionRecord extends Model
{
    protected $fillable = [
        'record_date', 'product_name', 'qty', 'unit', 'remark',
    ];

    protected $casts = [
        'record_date' => 'date',
        'qty' => 'decimal:2',
    ];
}
