<?php

namespace App\Support;

use App\Models\Inventory;

/**
 * v5.11.0：库存手动排序落库（inventories.sort_order）。
 *
 * 手机首页「库存速览」与记账页「进出存」（电脑 + 手机）共用同一份落库逻辑：
 * 传入当前显示顺序的库存 id 数组，按数组顺序写入 0..n-1。只改排序列，不碰库存数量与任何业务口径。
 */
class StockOrder
{
    /**
     * @param  array<int|string>  $ids
     */
    public static function apply(array $ids): void
    {
        $ids = array_values(array_filter(array_map(
            static fn ($id): ?int => is_numeric($id) ? (int) $id : null,
            $ids
        ), static fn (?int $id): bool => $id !== null));

        if ($ids === []) {
            return;
        }

        foreach ($ids as $index => $id) {
            Inventory::query()->whereKey($id)->update(['sort_order' => $index]);
        }
    }
}
