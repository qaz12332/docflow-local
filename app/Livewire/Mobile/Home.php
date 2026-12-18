<?php

namespace App\Livewire\Mobile;

use App\Livewire\Dashboard;
use App\Models\Inventory;
use Illuminate\View\View;
use Livewire\Attributes\Layout;

/**
 * v4.0.0 手机首页。
 *
 * 只复用 Dashboard 已有的只读汇总结果（parent::render() 返回的数据），
 * 换成手机专属的轻量入口视图。不覆写任何业务方法、不新增查询、不改桌面首页。
 */
#[Layout('layouts.mobile')]
class Home extends Dashboard
{
    /** v5.2.0：手机首页「库存速览」折叠态；只控制展示，默认收起，不触碰任何查询口径。 */
    public bool $stockCardOpen = false;

    /** 翻转库存速览卡片展开态，无其他副作用。 */
    public function toggleStockCard(): void
    {
        $this->stockCardOpen = !$this->stockCardOpen;
    }

    /**
     * v5.3.0：手机首页库存速览拖动排序后的落库（inventories.sort_order）。
     *
     * 传入的是首页当前显示顺序的库存 id 数组；按数组顺序写入 0..n-1。
     * 只改排序列，不碰库存数量与任何业务口径；记账页「进出存」按同一顺序展示。
     *
     * @param  array<int|string>  $ids
     */
    public function updateStockOrder(array $ids): void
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

    /**
     * 复用桌面首页的数据计算，仅替换视图。
     *
     * Dashboard::render() 已计算今日待办 / 关键数字；这里 getData() 透传，
     * 手机视图只展示入口卡与待办提示，不重复任何查询口径。
     *
     * v5.3.0：库存速览改为展示全部库存（可按手动 sort_order 拖动排序），
     * 排序规则：手动排序（NULL 排后）→ 数量升序 → id，未排过的现场与原先 qty 升序一致。
     */
    public function render(): View
    {
        $dashboardView = parent::render();

        $stockList = Inventory::query()
            ->orderByRaw('sort_order IS NULL')
            ->orderBy('sort_order')
            ->orderBy('qty')
            ->orderBy('id')
            ->get()
            ->map(static function (Inventory $inv): array {
                $qty = (float) $inv->qty;

                return [
                    'id' => (int) $inv->id,
                    'name' => $inv->product_name ?: '未命名库存',
                    'qty' => $qty,
                    'unit' => $inv->unit,
                    'level' => $qty <= 0 ? 'out' : ($qty < 10 ? 'low' : 'ok'),
                ];
            });

        return view('mobile.home', array_merge($dashboardView->getData(), [
            'stockList' => $stockList,
        ]));
    }
}
