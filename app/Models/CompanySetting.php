<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $table = 'company_settings';

    protected $fillable = [
        'company_name', 'brand_name', 'tax_number', 'address', 'phone', 'fax', 'email',
        'bank_name', 'bank_account', 'logo_path', 'seals',
    ];

    protected $casts = [
        'seals' => 'array',
    ];

    /**
     * 获取系统唯一的公司设置（单例，id=1）。
     */
    public static function current(): ?self
    {
        return static::find(1);
    }
}
