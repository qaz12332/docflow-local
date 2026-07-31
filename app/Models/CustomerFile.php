<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerFile extends Model
{
    protected $fillable = [
        'customer_id', 'file_name', 'file_path', 'file_type', 'file_size',
    ];

    protected $casts = [
        'file_size' => 'int',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * 获取可公开访问的 URL（storage link 后可直接访问）。
     */
    public function url(): string
    {
        return asset('storage/' . $this->file_path);
    }

    /**
     * 文件类型中文标签。
     */
    public function typeLabel(): string
    {
        return match ($this->file_type) {
            'license'      => '营业执照',
            'invoice_info' => '开票资料',
            default         => '其他文件',
        };
    }
}
