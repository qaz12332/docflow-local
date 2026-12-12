<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

    /** 产品附件（说明书 / SDS / 其他）。 */
    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class);
    }
}
