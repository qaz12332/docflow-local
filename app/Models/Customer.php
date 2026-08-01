<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code', 'name', 'contact_name', 'phone', 'email', 'address',
        'tax_number', 'bank_name', 'bank_account', 'shipping_address',
        'category', 'level', 'credit_limit', 'remark',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
    ];

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function salesRecords(): HasMany
    {
        return $this->hasMany(SalesRecord::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * 最近一张单据（用于客户列表「最近单据」快捷列）。
     */
    public function latestDocument(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Document::class)->latestOfMany();
    }

    public function files(): HasMany
    {
        return $this->hasMany(CustomerFile::class);
    }
}
