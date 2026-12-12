<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * 产品附件（说明书 / SDS / 其他）。
 *
 * 物理文件位于 storage/app/public/product-files/<product_id>/，DB 存相对路径。
 */
class ProductFile extends Model
{
    protected $fillable = [
        'file_name', 'file_path', 'file_type', 'file_size',
    ];

    protected $casts = [
        'file_size' => 'int',
    ];

    /** 本资料适用的产品（多对多反向）。 */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_file_product', 'file_id', 'product_id')
            ->withTimestamps();
    }

    /** 可公开访问的 URL（public disk 已建 storage 软链）。 */
    public function url(): string
    {
        return asset('storage/' . $this->file_path);
    }

    /** 附件类型的中文标签。 */
    public function typeLabel(): string
    {
        return match ($this->file_type) {
            'manual' => '说明书',
            'msds'   => 'SDS',
            default  => '其他',
        };
    }

    /** 图片与 PDF 可在浏览器直接预览，其余类型仅提供下载。 */
    public function isPreviewable(): bool
    {
        $extension = strtolower(pathinfo($this->file_path, PATHINFO_EXTENSION));

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true);
    }
}
