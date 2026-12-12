<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code', 'name', 'category', 'series', 'spec', 'unit', 'price', 'cost', 'supplier', 'remark',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost' => 'decimal:2',
    ];

    /** 产品资料（多对多：一份资料可挂多个产品）。 */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(ProductFile::class, 'product_file_product', 'product_id', 'file_id')
            ->withTimestamps();
    }
}
