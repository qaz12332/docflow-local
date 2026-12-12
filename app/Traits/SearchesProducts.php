<?php

namespace App\Traits;

use App\Models\Product;

/**
 * 搜索式产品选择器共用逻辑（展示层）。
 *
 * 只负责「按关键词找产品」与「把已选 id 解析成可读标签」，不改变
 * $attachedProductIds / $editProductIds 的 array 类型与业务语义；
 * 上传校验、写库、sync 仍由各组件原有实现负责。
 */
trait SearchesProducts
{
    /** 搜索结果最多渲染条数：上千产品时也不会一次铺满页面。 */
    private const PRODUCT_PICKER_LIMIT = 50;

    /**
     * 按产品名 / 编号 / 系列 / 分类模糊匹配，大小写不敏感。
     * 无关键词时返回空数组，由视图提示用户先输入关键词。
     *
     * @return array<int, array{id: int, label: string, code: string}>
     */
    protected function filterProductOptions(string $search): array
    {
        $keyword = trim($search);

        if ($keyword === '') {
            return [];
        }

        $term = '%' . mb_strtolower($keyword) . '%';

        return Product::query()
            ->where(function ($query) use ($term): void {
                $query->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(series) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(category) LIKE ?', [$term]);
            })
            ->orderBy('name')
            ->limit(self::PRODUCT_PICKER_LIMIT)
            ->get(['id', 'name', 'code', 'category'])
            ->map(fn (Product $product): array => [
                'id' => (int) $product->id,
                'label' => $product->name . ($product->category ? '（' . $product->category . '）' : ''),
                'code' => (string) ($product->code ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * 把已选 id 解析为展示标签，顺序与传入一致（首个 id 会影响上传目录）。
     *
     * @param array<int, mixed> $ids
     * @return array<int, array{id: int, label: string}>
     */
    protected function productChips(array $ids): array
    {
        $normalized = array_values(array_unique(array_map('intval', $ids)));

        if ($normalized === []) {
            return [];
        }

        $products = Product::query()
            ->whereIn('id', $normalized)
            ->get(['id', 'name', 'category'])
            ->keyBy(fn (Product $product): int => (int) $product->id);

        $chips = [];
        foreach ($normalized as $id) {
            $product = $products->get($id);

            if (! $product) {
                continue;
            }

            $chips[] = [
                'id' => $id,
                'label' => $product->name . ($product->category ? '（' . $product->category . '）' : ''),
            ];
        }

        return $chips;
    }

    /**
     * 切换 id 在数组中的存在性：已存在则移除，否则追加到末尾。
     *
     * @param array<int, mixed> $ids
     * @return array<int, int>
     */
    protected function toggleProductId(array $ids, int $productId): array
    {
        $normalized = array_values(array_unique(array_map('intval', $ids)));
        $position = array_search($productId, $normalized, true);

        if ($position === false) {
            $normalized[] = $productId;

            return $normalized;
        }

        unset($normalized[$position]);

        return array_values($normalized);
    }

    /**
     * 从数组移除指定 id，保持其余 id 的先后顺序。
     *
     * @param array<int, mixed> $ids
     * @return array<int, int>
     */
    protected function removeProductId(array $ids, int $productId): array
    {
        $normalized = array_values(array_unique(array_map('intval', $ids)));

        return array_values(array_filter(
            $normalized,
            fn (int $id): bool => $id !== $productId
        ));
    }
}
