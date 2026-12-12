<?php

namespace App\Support;

use App\Models\BrandAsset;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;

/**
 * 印章取章唯一入口：打印页与 PDF 导出只通过本类取章。
 *
 * 优先级（与架构 §4.2 一致）：
 *   ① data.seal.mode = 'none'            → null（本次不加章）
 *   ② data.seal.path 且物理文件存在      → 快照路径（本次用章，设置变更不影响）
 *   ③ data.seal.asset_id 指向资产存在    → 资产路径（软删资产也认，物理文件保留）
 *   ④ 无快照 / 快照失效                  → config/document_types.php 的 stamps 旧路径（历史单据回退）
 *   ⑤ 以上均不可用                        → null（如 manual/msds 的 stamp=none）
 *
 * 硬约束：历史单据无 data.seal 时，返回值必须与旧打印逻辑逐字一致——
 * 旧 DocumentPrintController 直接取 config('document_types.stamps.<key>')，
 * 不校验文件存在；因此 legacyPath() 同样不做文件存在性校验。
 */
class SealResolver
{
    /**
     * 取单据印章的相对路径（相对 storage/app/public/），不加章返回 null。
     */
    public static function relativePath(Document $doc): ?string
    {
        $seal = $doc->data['seal'] ?? null;

        if (is_array($seal)) {
            if (($seal['mode'] ?? null) === 'none') {
                return null;
            }

            $snapshotPath = $seal['path'] ?? null;
            if (is_string($snapshotPath) && $snapshotPath !== '' && self::fileExists($snapshotPath)) {
                return $snapshotPath;
            }

            $assetId = $seal['asset_id'] ?? null;
            if ($assetId !== null && $assetId !== '') {
                $asset = BrandAsset::withTrashed()->find((int) $assetId);
                if ($asset && self::fileExists($asset->file_path)) {
                    return $asset->file_path;
                }
            }

            // 快照存在但指向的文件/资产均失效：兜底回退旧路径，绝不出现「历史单据突然没章」。
            return self::legacyPath($doc);
        }

        // 键不存在 = 历史单据 → 走 config 旧路径（设置变更不影响）。
        return self::legacyPath($doc);
    }

    /**
     * 取单据印章的绝对路径（供 dompdf 嵌入）。无章或文件不存在返回 null。
     *
     * 旧 DocumentPdf 在拼 stampAbs 时会做 file_exists 校验，这里保持一致。
     */
    public static function resolveAbsolute(Document $doc): ?string
    {
        $relative = self::relativePath($doc);
        if ($relative === null || $relative === '') {
            return null;
        }

        // 生产环境等于 storage_path('app/public/'.$relative)；测试用 Storage::fake('public')
        // 时指向临时根，二者都能正确取到绝对路径。
        $absolute = Storage::disk('public')->path($relative);

        return is_file($absolute) ? $absolute : null;
    }

    /**
     * 历史单据回退：按单据类型的 stamp 键取 config 旧路径，不校验文件存在（与旧逻辑逐字一致）。
     */
    private static function legacyPath(Document $doc): ?string
    {
        $key = self::legacyKind((string) ($doc->type ?? ''));
        if ($key === null) {
            return null;
        }

        $path = config("document_types.stamps.{$key}");

        return is_string($path) && $path !== '' ? $path : null;
    }

    /**
     * 单据类型 → config stamps 键。
     *
     * 直接读 document_types.php 的 stamp 字段（而非硬编码映射），
     * 与旧打印逻辑 `$typeMeta['stamp']` 完全同源：任何类型配置变化都逐字同步，
     * stamp=none / 未配置的类型返回 null（不加章）。
     */
    private static function legacyKind(string $type): ?string
    {
        $stamp = config("document_types.types.{$type}.stamp");

        return is_string($stamp) && $stamp !== '' && $stamp !== 'none'
            ? $stamp
            : null;
    }

    /**
     * 相对路径对应的物理文件是否存在。
     */
    private static function fileExists(string $relative): bool
    {
        return Storage::disk('public')->exists($relative);
    }
}
