<?php

namespace App\Services;

use App\Models\BrandAsset;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * 品牌资产（Logo / 证照 / 多版本印章）领域服务。
 *
 * 设计要点：
 * - brand_assets 表是唯一真源；company_settings.seals 仅保留列兼容历史数据，运行时不读写。
 * - 同一 kind 只允许一条 is_default=true；设默认与删除顶替全部在同一事务内完成。
 * - 删除为软删除且保留物理文件，历史单据快照里的 file_path 始终可用。
 * - 一切新增资产均使用「时间戳 + 随机 hex」重命名，绝不拼客户端原始文件名入路径。
 */
class BrandAssetService
{
    /** 资产种类白名单（与 BrandAsset::KINDS 保持一致，集中在本服务校验入口）。 */
    public const KINDS = [
        'logo',
        'license_business',
        'license_invoice',
        'custom',
        'seal_business',
        'seal_finance',
        'seal_warehouse',
    ];

    /** 单文件上传上限：10MB（字节）。 */
    public const MAX_BYTES = 10485760;

    /** 允许 PDF 的种类（证照，含自定义）；印章与 Logo 仅图片。 */
    private const PDF_KINDS = ['license_business', 'license_invoice', 'custom'];

    /** 所有种类共用的图片扩展名白名单。 */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * 取某类未删除资产，按 sort_order、id 升序。
     *
     * @param  string  $kind  BrandAsset::KINDS 之一
     */
    public function assets(string $kind): Collection
    {
        $this->assertKind($kind);

        return BrandAsset::ofKind($kind)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * 取某类当前默认项（未删除）；没有则返回 null。
     */
    public function default(string $kind): ?BrandAsset
    {
        $this->assertKind($kind);

        return BrandAsset::ofKind($kind)
            ->isDefault()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    /**
     * 供下拉使用的 [id => 展示名] 映射。
     *
     * @return array<int, string>
     */
    public function options(string $kind): array
    {
        return $this->assets($kind)
            ->mapWithKeys(function (BrandAsset $asset): array {
                $label = trim((string) ($asset->label ?? ''));

                return [$asset->id => $label !== '' ? $label : $asset->kindLabel() . ' #' . $asset->id];
            })
            ->all();
    }

    /**
     * 上传并登记一个新资产。
     *
     * 规则：
     * - 校验 kind 白名单、扩展名白名单、大小上限；
     * - 物理文件落到 storage/app/public/brand/<kind>/<YmdHis>_<8位hex>.<ext>；
     * - 该类尚无默认项时新资产自动成为默认；Logo 每次上传都替换默认（同类只留一条默认）。
     *
     * @param  string  $kind  BrandAsset::KINDS 之一
     * @param  UploadedFile  $file  已由 Livewire WithFileUploads 接管的上传文件
     * @param  string|null  $label  展示名/备注，可空
     */
    public function upload(string $kind, UploadedFile $file, ?string $label = null): BrandAsset
    {
        $this->assertKind($kind);

        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = in_array($kind, self::PDF_KINDS, true)
            ? array_merge(self::IMAGE_EXTENSIONS, ['pdf'])
            : self::IMAGE_EXTENSIONS;

        if (! in_array($extension, $allowed, true)) {
            throw ValidationException::withMessages([
                'assetUpload' => '文件格式不支持，仅允许：' . implode(' / ', $allowed),
            ]);
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'assetUpload' => '文件不能超过 10MB。',
            ]);
        }

        $fileName = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $path = $file->storeAs('brand/' . $kind, $fileName, 'public');
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('品牌资产写入存储失败。');
        }

        $maxSort = (int) (BrandAsset::ofKind($kind)->max('sort_order') ?? 0);

        return DB::transaction(function () use ($kind, $file, $label, $path, $maxSort): BrandAsset {
            $hasDefault = BrandAsset::ofKind($kind)->isDefault()->exists();
            $shouldBeDefault = $kind === 'logo' || ! $hasDefault;

            if ($shouldBeDefault) {
                BrandAsset::ofKind($kind)->update(['is_default' => false]);
            }

            $asset = BrandAsset::create([
                'kind'        => $kind,
                'label'       => $label !== null && trim($label) !== '' ? trim($label) : null,
                'file_name'   => $file->getClientOriginalName(),
                'file_path'   => $path,
                'file_size'   => (int) $file->getSize(),
                'is_default'  => $shouldBeDefault,
                'sort_order'  => $maxSort + 1,
            ]);

            return $asset;
        });
    }

    /**
     * 把指定资产设为同类默认（同类互斥），事务内完成。
     */
    public function makeDefault(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $asset = BrandAsset::findOrFail($id);
            BrandAsset::ofKind($asset->kind)->update(['is_default' => false]);

            $asset->is_default = true;
            $asset->save();
        });
    }

    /**
     * 软删除资产；若删除的是默认项，则在【同一事务】内把同类剩余首条顶上。
     * 物理文件保留，历史单据快照仍可打开。
     */
    public function remove(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $asset = BrandAsset::findOrFail($id);
            $kind = $asset->kind;
            $wasDefault = (bool) $asset->is_default;

            $asset->delete();

            if (! $wasDefault) {
                return;
            }
            $next = BrandAsset::ofKind($kind)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();
            if ($next) {
                $next->is_default = true;
                $next->save();
            }
        });
    }

    /**
     * 按 id 取相对路径（含软删除记录——历史快照的印章文件必须仍可打开）。
     * 记录不存在时返回 null，由调用方（SealResolver）回退 config 旧路径。
     */
    public function pathFor(int $id): ?string
    {
        $asset = BrandAsset::withTrashed()->find($id);

        return $asset?->file_path;
    }

    /**
     * 修改资产展示名/备注。
     */
    public function saveLabel(int $id, string $label): void
    {
        $asset = BrandAsset::findOrFail($id);
        $asset->label = trim($label) !== '' ? trim($label) : null;
        $asset->save();
    }

    /**
     * 校验 kind 白名单。
     */
    private function assertKind(string $kind): void
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('未知的品牌资产种类：' . $kind);
        }
    }
}
