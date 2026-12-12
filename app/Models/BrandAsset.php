<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 品牌资产（Logo / 证照 / 多版本印章）唯一真源。
 *
 * 物理文件位于 storage/app/public/brand/<kind>/，DB 只存相对路径；
 * 软删除不删物理文件，保证历史单据的印章快照仍可打开。
 */
class BrandAsset extends Model
{
    use SoftDeletes;

    /** 资产种类白名单：证照与印章前缀区分，与 stamp key 映射清晰。 */
    public const KINDS = [
        'logo',
        'license_business',
        'license_invoice',
        'custom',
        'seal_business',
        'seal_finance',
        'seal_warehouse',
    ];

    protected $fillable = [
        'kind', 'label', 'file_name', 'file_path', 'file_size', 'is_default', 'sort_order',
    ];

    protected $casts = [
        'file_size' => 'int',
        'is_default' => 'bool',
        'sort_order' => 'int',
    ];

    /** 只取指定 kind 的未删除资产。 */
    public function scopeOfKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind', $kind);
    }

    /** 只取同类的默认项。 */
    public function scopeIsDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    /** 可公开访问的 URL（public disk 已建 storage 软链）。 */
    public function url(): string
    {
        return asset('storage/' . $this->file_path);
    }

    /** 资产种类的中文展示名。 */
    public function kindLabel(): string
    {
        return match ($this->kind) {
            'logo'             => '公司 Logo',
            'license_business' => '营业执照',
            'license_invoice'  => '开票资料',
            'custom'           => '自定义证照',
            'seal_business'    => '业务专用章',
            'seal_finance'     => '财务专用章',
            'seal_warehouse'   => '仓库专用章',
            default            => '其他资产',
        };
    }
}
